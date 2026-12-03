<?php

namespace GislerCMS\Helper;

use RuntimeException;
use ZipArchive;

/**
 * Class UpdateHelper
 * @package GislerCMS\Helper
 */
class UpdateHelper
{
    /**
     * Files every release package contains, checked before anything is installed
     */
    const REQUIRED_FILES = [
        'config/default.php',
        'public/index.php',
        'src/Application.php',
        'vendor/autoload.php'
    ];

    /**
     * Downloads the release package and extracts it into $updatePath.
     * Nothing outside $updatePath is changed, so a failed download leaves the installation as it is.
     *
     * @param string $url
     * @param string $updatePath
     * @return void
     * @throws RuntimeException if the package could not be downloaded or is not a complete release package
     */
    public static function download(string $url, string $updatePath): void
    {
        self::clear($updatePath);
        try {
            self::extractPackage($url, $updatePath);
        } catch (RuntimeException $e) {
            self::clear($updatePath);
            throw $e;
        }
    }

    /**
     * Replaces the installation in $rootPath with the package extracted into $updatePath
     *
     * @param string $rootPath
     * @param string $updatePath
     * @return void
     */
    public static function install(string $rootPath, string $updatePath): void
    {
        FileSystemHelper::remove($rootPath . '/cache');
        FileSystemHelper::remove($rootPath . '/mysql');
        FileSystemHelper::remove($rootPath . '/src');
        FileSystemHelper::remove($rootPath . '/templates');
        FileSystemHelper::remove($rootPath . '/translations');
        FileSystemHelper::remove($rootPath . '/vendor');
        FileSystemHelper::remove($rootPath . '/LICENSE');
        FileSystemHelper::remove($rootPath . '/README.md');
        FileSystemHelper::remove($rootPath . '/public/css');
        FileSystemHelper::remove($rootPath . '/public/editor');
        FileSystemHelper::remove($rootPath . '/public/img');
        FileSystemHelper::remove($rootPath . '/public/js');

        self::moveFolder($rootPath, $updatePath, $updatePath);
    }

    /**
     * @param string $url
     * @param string $updatePath
     * @return void
     * @throws RuntimeException
     */
    private static function extractPackage(string $url, string $updatePath): void
    {
        if ($url === '') {
            throw new RuntimeException('no download url available');
        }

        $zipPath = $updatePath . '/gislercms.zip';
        if (!@copy($url, $zipPath)) {
            $error = error_get_last();
            throw new RuntimeException(sprintf('download of %s failed: %s', $url, $error['message'] ?? 'unknown error'));
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('downloaded file is not a zip archive');
        }
        foreach (self::REQUIRED_FILES as $file) {
            if ($zip->locateName($file) === false) {
                $zip->close();
                throw new RuntimeException(sprintf('downloaded package is missing %s', $file));
            }
        }
        $extracted = $zip->extractTo($updatePath);
        $zip->close();
        FileSystemHelper::remove($zipPath);

        if (!$extracted) {
            throw new RuntimeException('downloaded package could not be extracted');
        }
    }

    /**
     * Empties $dir, creates it if it does not exist
     *
     * @param string $dir
     * @return void
     */
    private static function clear(string $dir): void
    {
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
            return;
        }
        foreach (glob($dir . '/{,.}[!.,!..]*', GLOB_BRACE) ?: [] as $file) {
            FileSystemHelper::remove($file);
        }
    }

    /**
     * @param string $rootPath
     * @param string $updatePath
     * @param string $subPath
     * @return void
     */
    private static function moveFolder(string $rootPath, string $updatePath, string $subPath): void
    {
        foreach (glob($subPath . '/{,.}[!.,!..]*', GLOB_BRACE) ?: [] as $file) {
            $relPath = substr($file, strlen($updatePath) + 1);
            $toPath = $rootPath . '/' . $relPath;
            if (is_file($file) || !file_exists($toPath)) {
                rename($file, $toPath);
            } else {
                self::moveFolder($rootPath, $updatePath, $file);
                FileSystemHelper::remove($file);
            }
        }
    }
}
