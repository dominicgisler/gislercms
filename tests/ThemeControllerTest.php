<?php

use GislerCMS\Controller\Admin\Misc\ThemeController;
use GislerCMS\Helper\FileSystemHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ThemeControllerTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gcms-theme-test-' . uniqid();
        mkdir($this->dir . '/gcms-default', 0755, true);
        mkdir($this->dir . '/my-theme', 0755, true);
        touch($this->dir . '/not-a-theme.txt');
    }

    protected function tearDown(): void
    {
        FileSystemHelper::remove($this->dir);
    }

    public function testGetInstalledThemesListsFoldersOnly(): void
    {
        $this->assertSame(['gcms-default', 'my-theme'], ThemeController::getInstalledThemes($this->dir));
    }

    public function testGetThemeNameFromUploadedFile(): void
    {
        $this->assertSame('my-theme', ThemeController::getThemeName('my-theme.zip'));
        $this->assertSame('theme_v1.2', ThemeController::getThemeName('theme_v1.2.zip'));
        $this->assertSame('my-theme', ThemeController::getThemeName('C:\\Users\\me\\my-theme.zip'));
    }

    #[DataProvider('invalidFilenames')]
    public function testGetThemeNameRejectsUnsafeNames(string $filename): void
    {
        $this->assertNull(ThemeController::getThemeName($filename));
    }

    public static function invalidFilenames(): array
    {
        return [
            'empty' => [''],
            'only extension' => ['.zip'],
            'dot' => ['..zip'],
            'dot dot' => ['...zip'],
            'hidden' => ['.hidden.zip'],
            'space' => ['my theme.zip'],
            'quote' => ["my'theme.zip"],
        ];
    }
}
