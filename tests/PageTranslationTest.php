<?php

use GislerCMS\Model\Page;
use GislerCMS\Model\PageTranslation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PageTranslationTest extends TestCase
{
    #[DataProvider('visibilities')]
    public function testIsPublic(bool $expected, bool $pageEnabled, bool $trash, bool $translationEnabled): void
    {
        $page = new Page(1, 'Page', $pageEnabled, $trash);
        $translation = new PageTranslation(1, $page, null, 'page', enabled: $translationEnabled);

        $this->assertSame($expected, $translation->isPublic());
    }

    public static function visibilities(): array
    {
        return [
            'visible' => [true, true, false, true],
            'page disabled' => [false, false, false, true],
            'page in trash' => [false, true, true, true],
            'translation disabled' => [false, true, false, false],
        ];
    }

    public function testMissingTranslationIsNotPublic(): void
    {
        $this->assertFalse((new PageTranslation())->isPublic());
    }
}
