<?php

use GislerCMS\Helper\FileSystemHelper;
use GislerCMS\Helper\UpdateHelper;
use PHPUnit\Framework\TestCase;

final class UpdateHelperTest extends TestCase
{
    private string $dir;
    private string $updatePath;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gcms-update-test-' . uniqid();
        $this->updatePath = $this->dir . '/root/update';
        mkdir($this->updatePath, 0755, true);
    }

    protected function tearDown(): void
    {
        FileSystemHelper::remove($this->dir);
    }

    /**
     * @param array $files path => content
     * @return string path of the zip
     */
    private function createZip(array $files): string
    {
        $path = $this->dir . '/package-' . uniqid() . '.zip';
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        return $path;
    }

    /**
     * @param array $extra
     * @return string path of the zip
     */
    private function createPackage(array $extra = []): string
    {
        $files = [];
        foreach (UpdateHelper::REQUIRED_FILES as $file) {
            $files[$file] = 'new ' . $file;
        }
        return $this->createZip(array_merge($files, $extra));
    }

    private function assertUpdateFolderEmpty(): void
    {
        $this->assertDirectoryExists($this->updatePath);
        $this->assertSame([], array_values(array_diff(scandir($this->updatePath), ['.', '..'])));
    }

    public function testDownloadExtractsPackage(): void
    {
        file_put_contents($this->updatePath . '/leftover.txt', 'old');

        UpdateHelper::download($this->createPackage(['public/js/app.js' => 'js']), $this->updatePath);

        $this->assertFileExists($this->updatePath . '/vendor/autoload.php');
        $this->assertFileExists($this->updatePath . '/public/js/app.js');
        $this->assertFileDoesNotExist($this->updatePath . '/gislercms.zip');
        $this->assertFileDoesNotExist($this->updatePath . '/leftover.txt');
    }

    public function testDownloadCreatesMissingUpdateFolder(): void
    {
        FileSystemHelper::remove($this->updatePath);

        UpdateHelper::download($this->createPackage(), $this->updatePath);

        $this->assertFileExists($this->updatePath . '/config/default.php');
    }

    public function testDownloadFailsWithoutUrl(): void
    {
        try {
            UpdateHelper::download('', $this->updatePath);
            $this->fail('expected an exception');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('no download url', $e->getMessage());
        }
        $this->assertUpdateFolderEmpty();
    }

    public function testDownloadFailsWhenFileIsUnreachable(): void
    {
        try {
            UpdateHelper::download($this->dir . '/does-not-exist.zip', $this->updatePath);
            $this->fail('expected an exception');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('download of', $e->getMessage());
        }
        $this->assertUpdateFolderEmpty();
    }

    public function testDownloadRejectsFileThatIsNoZip(): void
    {
        $path = $this->dir . '/error.html';
        file_put_contents($path, '<html>Not Found</html>');

        try {
            UpdateHelper::download($path, $this->updatePath);
            $this->fail('expected an exception');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('not a zip', $e->getMessage());
        }
        $this->assertUpdateFolderEmpty();
    }

    public function testDownloadRejectsEmptyFile(): void
    {
        $path = $this->dir . '/empty.zip';
        touch($path);

        $this->expectException(RuntimeException::class);
        try {
            UpdateHelper::download($path, $this->updatePath);
        } finally {
            $this->assertUpdateFolderEmpty();
        }
    }

    public function testDownloadRejectsIncompletePackage(): void
    {
        $path = $this->createZip(['config/default.php' => 'cfg', 'public/index.php' => 'index']);

        try {
            UpdateHelper::download($path, $this->updatePath);
            $this->fail('expected an exception');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('missing src/Application.php', $e->getMessage());
        }
        $this->assertUpdateFolderEmpty();
    }

    public function testInstallReplacesCodeAndKeepsSiteFiles(): void
    {
        $root = $this->dir . '/root';
        $existing = [
            'src/Old.php' => 'old code',
            'vendor/old/package.php' => 'old vendor',
            'config/default.php' => 'old default',
            'config/local.php' => 'site config',
            'public/uploads/photo.jpg' => 'photo',
            'themes/custom/theme.json' => 'custom theme',
        ];
        foreach ($existing as $file => $content) {
            @mkdir(dirname($root . '/' . $file), 0755, true);
            file_put_contents($root . '/' . $file, $content);
        }

        UpdateHelper::download($this->createPackage(['themes/gcms-default/theme.json' => 'default theme']), $this->updatePath);
        UpdateHelper::install($root, $this->updatePath);

        $this->assertFileDoesNotExist($root . '/src/Old.php');
        $this->assertFileDoesNotExist($root . '/vendor/old/package.php');
        $this->assertStringEqualsFile($root . '/src/Application.php', 'new src/Application.php');
        $this->assertStringEqualsFile($root . '/vendor/autoload.php', 'new vendor/autoload.php');
        $this->assertStringEqualsFile($root . '/config/default.php', 'new config/default.php');
        $this->assertStringEqualsFile($root . '/config/local.php', 'site config');
        $this->assertStringEqualsFile($root . '/public/uploads/photo.jpg', 'photo');
        $this->assertStringEqualsFile($root . '/themes/custom/theme.json', 'custom theme');
        $this->assertStringEqualsFile($root . '/themes/gcms-default/theme.json', 'default theme');
        $this->assertUpdateFolderEmpty();
    }
}
