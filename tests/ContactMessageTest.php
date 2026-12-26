<?php

use GislerCMS\Controller\Module\ContactModuleController;
use GislerCMS\Model\ContactMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContactMessageTest extends TestCase
{
    const ELEMENTS = [
        'name' => ['type' => 'text', 'label' => 'Name'],
        'title' => ['type' => 'title', 'label' => 'Title'],
        'phone' => ['type' => 'text'],
        'terms' => ['type' => 'checkbox', 'label' => 'Terms'],
        'topic' => ['type' => 'select', 'label' => 'Topic', 'options' => ['a' => 'First topic', 'b' => 'Second topic']],
        'message' => ['type' => 'textarea', 'label' => 'Message']
    ];

    private function message(array $values): ContactMessage
    {
        $message = new ContactMessage();
        $message->setFields(ContactModuleController::getMessageFields(self::ELEMENTS, $values));
        return $message;
    }

    public function testFieldsContainLabelsAndSelectedOptions(): void
    {
        $message = $this->message(['name' => 'Max', 'phone' => '', 'terms' => 'on', 'topic' => 'b', 'message' => "Hi\nthere"]);
        $this->assertSame([
            ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'value' => 'Max'],
            // elements without a label show their key, like in the email
            ['name' => 'phone', 'label' => 'phone', 'type' => 'text', 'value' => ''],
            ['name' => 'terms', 'label' => 'Terms', 'type' => 'checkbox', 'value' => 'on'],
            ['name' => 'topic', 'label' => 'Topic', 'type' => 'select', 'value' => 'Second topic'],
            ['name' => 'message', 'label' => 'Message', 'type' => 'textarea', 'value' => "Hi\nthere"]
        ], $message->getFields());
    }

    public function testFieldsAcceptUnexpectedValues(): void
    {
        $values = array_column($this->message([
            'name' => ['x', ['nested']],
            'terms' => null,
            'topic' => ['a', 'b', 'unknown'],
            'message' => "invalid \xB1 utf-8"
        ])->getFields(), 'value', 'name');

        $this->assertSame('x', $values['name']);
        $this->assertSame('', $values['terms']);
        $this->assertSame('First topic, Second topic, unknown', $values['topic']);
        $this->assertSame("invalid \u{FFFD} utf-8", $values['message']);
    }

    public function testInputIsStoredAsAscii(): void
    {
        $message = $this->message(['message' => 'Grüsse 👋']);
        $this->assertMatchesRegularExpression('/^[\x20-\x7E]+$/', $message->getInput());
        $this->assertSame('Grüsse 👋', $message->getFields()[0]['value']);
    }

    public function testPreview(): void
    {
        $message = $this->message(['name' => 'Max', 'phone' => '', 'terms' => 'on', 'message' => "Grüsse\n\n  aus Bern"]);
        $this->assertSame('Max, Grüsse aus Bern', $message->getPreview());
        $this->assertSame('Max, Grü…', $message->getPreview(8));
        $this->assertSame('', (new ContactMessage())->getPreview());
    }

    public function testStorageIsDisabledByDefault(): void
    {
        $this->assertFalse(ContactModuleController::isStorageEnabled([]));
        $this->assertFalse(ContactModuleController::isStorageEnabled(['storage' => ['retention_days' => 30]]));
        $this->assertFalse(ContactModuleController::isStorageEnabled(ContactModuleController::getExampleConfig()));
        $this->assertTrue(ContactModuleController::isStorageEnabled(['storage' => ['enable' => true]]));
    }

    #[DataProvider('retentionProvider')]
    public function testRetentionDays(int $expected, array $config): void
    {
        $this->assertSame($expected, ContactModuleController::getRetentionDays($config));
    }

    /**
     * An invalid value must never delete messages
     */
    public static function retentionProvider(): array
    {
        return [
            'number' => [30, ['storage' => ['retention_days' => 30]]],
            'numeric string' => [30, ['storage' => ['retention_days' => '30']]],
            'no storage' => [0, []],
            'no value' => [0, ['storage' => ['enable' => true]]],
            'zero' => [0, ['storage' => ['retention_days' => 0]]],
            'negative' => [0, ['storage' => ['retention_days' => -1]]],
            'null' => [0, ['storage' => ['retention_days' => null]]],
            'text' => [0, ['storage' => ['retention_days' => 'never']]],
            'list' => [0, ['storage' => ['retention_days' => [30]]]],
            'storage is no object' => [0, ['storage' => true]]
        ];
    }
}
