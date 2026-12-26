<?php

use GislerCMS\Helper\FileSystemHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FileSystemHelperTest extends TestCase
{
    public function testJoinInsideAppendsRelativePaths(): void
    {
        $this->assertSame('/var/www/templates/assets/favicon.ico', FileSystemHelper::joinInside('/var/www/templates/assets', 'favicon.ico'));
        $this->assertSame('/var/www/templates/assets/css/style.css', FileSystemHelper::joinInside('/var/www/templates/assets/', 'css/style.css'));
        $this->assertSame('/var/www/templates/assets/a..b/x.js', FileSystemHelper::joinInside('/var/www/templates/assets', 'a..b/x.js'));
    }

    #[DataProvider('unsafePaths')]
    public function testJoinInsideRejectsPathsLeavingTheBaseDir(string $path): void
    {
        $this->assertNull(FileSystemHelper::joinInside('/var/www/templates/assets', $path));
    }

    public static function unsafePaths(): array
    {
        return [
            'empty' => [''],
            'parent' => ['..'],
            'parent of parent' => ['../../config/local.php'],
            'parent in the middle' => ['css/../../config/local.php'],
            'parent with backslash' => ['css\\..\\..\\config\\local.php'],
            'absolute' => ['/etc/passwd'],
            'absolute with backslash' => ['\\etc\\passwd'],
            'windows drive' => ['C:\\Windows\\win.ini'],
            'null byte' => ["favicon.ico\0.php"],
        ];
    }
}
