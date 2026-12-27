<?php

use GislerCMS\Model\DbModel;
use GislerCMS\Model\Language;
use GislerCMS\Model\PostTranslation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PostTranslationTest extends TestCase
{
    #[DataProvider('posts')]
    public function testGetByNameOnlyFindsPublishedPosts(bool $expected, int $enabled, int $trash, string $publishAt, int $transEnabled): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec("
            CREATE TABLE cms__language (language_id INTEGER, locale TEXT, description TEXT, enabled INTEGER, created_at TEXT, updated_at TEXT);
            CREATE TABLE cms__post (
                post_id INTEGER, name TEXT, enabled INTEGER, trash INTEGER, fk_language_id INTEGER, categories TEXT, publish_at TEXT,
                created_at TEXT, updated_at TEXT
            );
            CREATE TABLE cms__post_attribute (post_attribute_id INTEGER, fk_post_id INTEGER, name TEXT, value TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE cms__post_translation (
                post_translation_id INTEGER, fk_post_id INTEGER, fk_language_id INTEGER, name TEXT, title TEXT, content TEXT,
                meta_keywords TEXT, meta_description TEXT, meta_author TEXT, meta_copyright TEXT, meta_image TEXT, enabled INTEGER,
                created_at TEXT, updated_at TEXT
            );
            INSERT INTO cms__language VALUES (1, 'de', 'Deutsch', 1, '', '');
            INSERT INTO cms__post VALUES (1, 'Post', $enabled, $trash, 1, 'news', '$publishAt', '', '');
            INSERT INTO cms__post_translation VALUES (1, 1, 1, 'post', '', '', '', '', '', '', '', $transEnabled, '', '');
        ");
        DbModel::init($pdo);

        $post = PostTranslation::getByName('post', new Language(1, 'de'));
        $this->assertSame($expected, $post->getPostTranslationId() > 0);
    }

    public static function posts(): array
    {
        return [
            'published' => [true, 1, 0, '2020-01-01 00:00:00', 1],
            'post disabled' => [false, 0, 0, '2020-01-01 00:00:00', 1],
            'post in trash' => [false, 1, 1, '2020-01-01 00:00:00', 1],
            'not published yet' => [false, 1, 0, '9999-01-01 00:00:00', 1],
            'translation disabled' => [false, 1, 0, '2020-01-01 00:00:00', 0],
        ];
    }
}
