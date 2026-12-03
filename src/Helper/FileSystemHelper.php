<?php

namespace GislerCMS\Helper;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class FileSystemHelper
{
    /**
     * Appends $relPath to $baseDir, returns null if $relPath could point outside of $baseDir
     * (empty, absolute, containing a ".." segment or a null byte).
     * The check works on the path string only, so symlinks inside $baseDir keep working.
     *
     * @param string $baseDir
     * @param string $relPath
     * @return string|null
     */
    public static function joinInside(string $baseDir, string $relPath): ?string
    {
        if ($relPath === '' || str_contains($relPath, "\0") || preg_match('#^([/\\\\]|[a-zA-Z]:)#', $relPath)) {
            return null;
        }
        foreach (preg_split('#[/\\\\]#', $relPath) as $segment) {
            if ($segment === '..') {
                return null;
            }
        }
        return rtrim($baseDir, '/\\') . '/' . $relPath;
    }

    /**
     * @param string $path
     */
    public static function remove(string $path): void
    {
        if (file_exists($path)) {
            if (is_dir($path)) {
                $it = new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS);
                $files = new RecursiveIteratorIterator($it,
                    RecursiveIteratorIterator::CHILD_FIRST);
                foreach ($files as $file) {
                    if ($file->isDir()) {
                        rmdir($file->getRealPath());
                    } else {
                        unlink($file->getRealPath());
                    }
                }
                rmdir($path);
            } else if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
