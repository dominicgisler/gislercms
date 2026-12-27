<?php

use GislerCMS\Model\DbModel;
use GislerCMS\Model\Language;
use GislerCMS\Model\PageTranslation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WidgetTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->exec("
            CREATE TABLE cms__language (language_id INTEGER, locale TEXT, description TEXT, enabled INTEGER, created_at TEXT, updated_at TEXT);
            CREATE TABLE cms__widget (widget_id INTEGER, name TEXT, enabled INTEGER, trash INTEGER, fk_language_id INTEGER, created_at TEXT, updated_at TEXT);
            CREATE TABLE cms__widget_translation (
                widget_translation_id INTEGER PRIMARY KEY, fk_widget_id INTEGER, fk_language_id INTEGER, content TEXT, enabled INTEGER,
                created_at TEXT DEFAULT '', updated_at TEXT DEFAULT ''
            );
            INSERT INTO cms__language VALUES (1, 'de', 'Deutsch', 1, '', ''), (2, 'en', 'English', 1, '', '');
        ");
        DbModel::init($this->pdo);
    }

    /**
     * Adds a widget with german as default language
     *
     * @param int $id
     * @param string $name
     * @param bool $enabled
     * @param bool $trash
     * @param array $translations language id => [content, enabled]
     */
    private function addWidget(int $id, string $name, bool $enabled, bool $trash, array $translations): void
    {
        $this->pdo->prepare("INSERT INTO cms__widget VALUES (?, ?, ?, ?, 1, '', '')")->execute([$id, $name, (int)$enabled, (int)$trash]);
        foreach ($translations as $language => [$content, $transEnabled]) {
            $this->pdo->prepare('INSERT INTO cms__widget_translation (fk_widget_id, fk_language_id, content, enabled) VALUES (?, ?, ?, ?)')
                ->execute([$id, $language, $content, (int)$transEnabled]);
        }
    }

    private function render(string $content, Language $language): string
    {
        $page = new PageTranslation(1, null, $language, content: $content);
        $page->replaceWidgets();
        return $page->getContent();
    }

    #[DataProvider('widgets')]
    public function testPagesOnlyShowPublishedWidgets(string $de, string $en, bool $enabled, bool $trash, array $translations): void
    {
        $this->addWidget(1, 'footer', $enabled, $trash, $translations);

        $html = '<p>a</p><pre class="widget">footer</pre><p>b</p>';
        $this->assertSame('<p>a</p>' . $de . '<p>b</p>', $this->render($html, new Language(1, 'de')));
        $this->assertSame('<p>a</p>' . $en . '<p>b</p>', $this->render($html, new Language(2, 'en')));
    }

    public static function widgets(): array
    {
        return [
            'published' => ['DE', 'EN', true, false, [1 => ['DE', true], 2 => ['EN', true]]],
            'disabled' => ['', '', false, false, [1 => ['DE', true], 2 => ['EN', true]]],
            'in trash' => ['', '', true, true, [1 => ['DE', true], 2 => ['EN', true]]],
            'falls back to default language' => ['DE', 'DE', true, false, [1 => ['DE', true]]],
            'falls back if translation is disabled' => ['DE', 'DE', true, false, [1 => ['DE', true], 2 => ['EN', false]]],
            'default translation disabled' => ['', 'EN', true, false, [1 => ['DE', false], 2 => ['EN', true]]],
            'all translations disabled' => ['', '', true, false, [1 => ['DE', false], 2 => ['EN', false]]],
            'without translations' => ['', '', true, false, []],
        ];
    }

    public function testHiddenWidgetsInsideOfWidgetsAreNotShown(): void
    {
        $this->addWidget(1, 'outer', true, false, [1 => ['[<pre class="widget">inner</pre><pre class="widget">hidden</pre>]', true]]);
        $this->addWidget(2, 'inner', true, false, [1 => ['INNER', true]]);
        $this->addWidget(3, 'hidden', false, false, [1 => ['HIDDEN', true]]);

        $this->assertSame('[INNER]', $this->render('<pre class="widget">outer</pre>', new Language(1, 'de')));
    }
}
