<?php

use GislerCMS\Model\DbModel;
use GislerCMS\Model\Page;
use GislerCMS\Model\PageTranslation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PageTranslationTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->exec("
            CREATE TABLE cms__language (language_id INTEGER, locale TEXT, description TEXT, enabled INTEGER, created_at TEXT, updated_at TEXT);
            CREATE TABLE cms__page (page_id INTEGER, name TEXT, enabled INTEGER, trash INTEGER, fk_language_id INTEGER, created_at TEXT, updated_at TEXT);
            CREATE TABLE cms__page_translation (
                page_translation_id INTEGER PRIMARY KEY, fk_page_id INTEGER, fk_language_id INTEGER, name TEXT, title TEXT, content TEXT,
                meta_keywords TEXT, meta_description TEXT, meta_author TEXT, meta_copyright TEXT, meta_image TEXT, enabled INTEGER,
                created_at TEXT DEFAULT '', updated_at TEXT DEFAULT ''
            );
            INSERT INTO cms__language VALUES (1, 'de', 'Deutsch', 1, '', ''), (2, 'en', 'English', 1, '', '');
        ");
        DbModel::init($this->pdo);
    }

    /**
     * Adds a page with german as default language
     *
     * @param int $id
     * @param bool $enabled
     * @param bool $trash
     * @param array $translations language id => [name, enabled]
     */
    private function addPage(int $id, bool $enabled, bool $trash, array $translations): void
    {
        $this->pdo->prepare("INSERT INTO cms__page VALUES (?, ?, ?, ?, 1, '', '')")
            ->execute([$id, 'Page ' . $id, (int)$enabled, (int)$trash]);
        foreach ($translations as $language => [$name, $transEnabled]) {
            $this->pdo->prepare('INSERT INTO cms__page_translation (fk_page_id, fk_language_id, name, enabled) VALUES (?, ?, ?, ?)')
                ->execute([$id, $language, $name, (int)$transEnabled]);
        }
    }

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

    public function testDefaultByNamePrefersTheDefaultLanguage(): void
    {
        $this->addPage(1, true, false, [2 => ['team', true], 1 => ['team', true]]);

        $this->assertSame('de', PageTranslation::getDefaultByName('team')->getLanguage()->getLocale());
    }

    public function testDefaultByNamePrefersPublicTranslations(): void
    {
        $this->addPage(1, true, false, [1 => ['team', false], 2 => ['team', true]]);

        $page = PageTranslation::getDefaultByName('team');
        $this->assertSame('en', $page->getLanguage()->getLocale());
        $this->assertTrue($page->isPublic());
    }

    public function testDefaultByNamePrefersPublicPages(): void
    {
        $this->addPage(1, true, true, [1 => ['news', true]]);
        $this->addPage(2, true, false, [2 => ['news', true]]);

        $this->assertSame(2, PageTranslation::getDefaultByName('news')->getPage()->getPageId());
    }

    public function testDefaultByNameFindsTheDisabledErrorPage(): void
    {
        $this->addPage(1, false, false, [1 => ['error-404', true], 2 => ['error-404', true]]);

        $page = PageTranslation::getDefaultByName('error-404');
        $this->assertSame('de', $page->getLanguage()->getLocale());
        $this->assertFalse($page->isPublic());
    }

    public function testDefaultByNameDoesNotReplaceHiddenPageWithItsParent(): void
    {
        $this->addPage(1, true, false, [1 => ['blog', true]]);
        $this->addPage(2, true, true, [1 => ['blog/old', true]]);

        $this->assertFalse(PageTranslation::getDefaultByName('blog/old')->isPublic());
        $this->assertSame('blog', PageTranslation::getDefaultByName('blog/unknown')->getName());
    }
}
