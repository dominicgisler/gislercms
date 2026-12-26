<?php

namespace GislerCMS\Model;

use Exception;
use PDO;
use PDOStatement;

/**
 * A message submitted through a contact module
 *
 * @package GislerCMS\Model
 */
class ContactMessage extends DbModel
{
    /**
     * @var int
     */
    private int $contactMessageId;

    /**
     * @var int
     */
    private int $moduleId;

    /**
     * @var string
     */
    private string $input;

    /**
     * @var bool
     */
    private bool $emailSent;

    /**
     * @var bool
     */
    private bool $read;

    /**
     * @var string
     */
    private string $createdAt;

    /**
     * @var string
     */
    private string $updatedAt;

    /**
     * @var string
     */
    protected static string $table = 'cms__contact_message';

    /**
     * ContactMessage constructor.
     * @param int $contactMessageId
     * @param int $moduleId
     * @param string $input
     * @param bool $emailSent
     * @param bool $read
     * @param string $createdAt
     * @param string $updatedAt
     */
    public function __construct(
        int    $contactMessageId = 0,
        int    $moduleId = 0,
        string $input = '',
        bool   $emailSent = false,
        bool   $read = false,
        string $createdAt = '',
        string $updatedAt = ''
    )
    {
        $this->contactMessageId = $contactMessageId;
        $this->moduleId = $moduleId;
        $this->input = $input;
        $this->emailSent = $emailSent;
        $this->read = $read;
        $this->createdAt = $createdAt;
        $this->updatedAt = $updatedAt;
    }

    /**
     * @param string $where
     * @param array $args
     * @return ContactMessage[]
     * @throws Exception
     */
    public static function getWhere(string $where = '', array $args = []): array
    {
        $arr = [];
        $stmt = self::getPDO()->prepare("SELECT * FROM `cms__contact_message` " . (!empty($where) ? 'WHERE ' . $where : ''));
        if ($stmt instanceof PDOStatement) {
            $stmt->execute($args);
            $messages = $stmt->fetchAll(PDO::FETCH_OBJ);
            foreach ($messages as $message) {
                $arr[] = new ContactMessage(
                    $message->contact_message_id,
                    $message->fk_module_id,
                    $message->input,
                    $message->email_sent,
                    $message->is_read,
                    $message->created_at,
                    $message->updated_at
                );
            }
        }
        return $arr;
    }

    /**
     * @param string $where
     * @param array $args
     * @return ContactMessage
     * @throws Exception
     */
    public static function getObjectWhere(string $where = '', array $args = []): ContactMessage
    {
        $arr = self::getWhere($where, $args);
        if (sizeof($arr) > 0) {
            return reset($arr);
        }
        return new ContactMessage();
    }

    /**
     * @param int $id
     * @return ContactMessage
     * @throws Exception
     */
    public static function get(int $id): ContactMessage
    {
        return self::getObjectWhere('`contact_message_id` = ?', [$id]);
    }

    /**
     * Deletes the messages of a module that are older than the given number of days
     *
     * @param int $moduleId
     * @param int $days 0 keeps the messages indefinitely
     * @return void
     * @throws Exception
     */
    public static function deleteExpired(int $moduleId, int $days): void
    {
        if ($days < 1) {
            return;
        }
        // the database compares with its own clock, it also sets created_at
        // the limit of about 100 years avoids an overflow of the date
        $stmt = self::getPDO()->prepare(sprintf("
            DELETE FROM `cms__contact_message`
            WHERE `fk_module_id` = ? AND `created_at` < DATE_SUB(NOW(), INTERVAL %d DAY)
        ", min($days, 36500)));
        $stmt->execute([$moduleId]);
    }

    /**
     * @return ContactMessage|null
     * @throws Exception
     */
    public function save(): ?ContactMessage
    {
        $pdo = self::getPDO();
        if ($this->getContactMessageId() > 0) {
            $stmt = $pdo->prepare("
                UPDATE `cms__contact_message`
                SET `fk_module_id` = ?, `input` = ?, `email_sent` = ?, `is_read` = ?
                WHERE `contact_message_id` = ?
            ");
            $res = $stmt->execute([
                $this->getModuleId(),
                $this->getInput(),
                $this->isEmailSent() ? 1 : 0,
                $this->isRead() ? 1 : 0,
                $this->getContactMessageId()
            ]);
            return $res ? self::get($this->getContactMessageId()) : null;
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO `cms__contact_message` (`fk_module_id`, `input`, `email_sent`, `is_read`)
                VALUES (?, ?, ?, ?)
            ");
            $res = $stmt->execute([
                $this->getModuleId(),
                $this->getInput(),
                $this->isEmailSent() ? 1 : 0,
                $this->isRead() ? 1 : 0
            ]);
            return $res ? self::get($pdo->lastInsertId()) : null;
        }
    }

    /**
     * @return bool
     * @throws Exception
     */
    public function delete(): bool
    {
        $pdo = self::getPDO();
        if ($this->getContactMessageId() > 0) {
            $stmt = $pdo->prepare("
                DELETE FROM `cms__contact_message`
                WHERE `contact_message_id` = ?
            ");
            return $stmt->execute([$this->getContactMessageId()]);
        }
        return false;
    }

    /**
     * @return array list of fields with the keys name, label, type and value
     */
    public function getFields(): array
    {
        $fields = json_decode($this->getInput(), true);
        return is_array($fields) ? $fields : [];
    }

    /**
     * @param array $fields list of fields with the keys name, label, type and value
     */
    public function setFields(array $fields): void
    {
        // json_encode escapes everything outside of ASCII, so emojis work with any charset of the database
        $this->setInput(json_encode($fields, JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * @param int $length
     * @return string the entered values in one line, without checkboxes
     */
    public function getPreview(int $length = 100): string
    {
        $values = [];
        foreach ($this->getFields() as $field) {
            if ($field['type'] !== 'checkbox' && $field['value'] !== '') {
                $values[] = $field['value'];
            }
        }
        $preview = trim(preg_replace('/\s+/u', ' ', implode(', ', $values)));
        return mb_strlen($preview) > $length ? mb_substr($preview, 0, $length) . '…' : $preview;
    }

    /**
     * @return int
     */
    public function getContactMessageId(): int
    {
        return $this->contactMessageId;
    }

    /**
     * @param int $contactMessageId
     */
    public function setContactMessageId(int $contactMessageId): void
    {
        $this->contactMessageId = $contactMessageId;
    }

    /**
     * @return int
     */
    public function getModuleId(): int
    {
        return $this->moduleId;
    }

    /**
     * @param int $moduleId
     */
    public function setModuleId(int $moduleId): void
    {
        $this->moduleId = $moduleId;
    }

    /**
     * @return string
     */
    public function getInput(): string
    {
        return $this->input;
    }

    /**
     * @param string $input
     */
    public function setInput(string $input): void
    {
        $this->input = $input;
    }

    /**
     * @return bool
     */
    public function isEmailSent(): bool
    {
        return $this->emailSent;
    }

    /**
     * @param bool $emailSent
     */
    public function setEmailSent(bool $emailSent): void
    {
        $this->emailSent = $emailSent;
    }

    /**
     * @return bool
     */
    public function isRead(): bool
    {
        return $this->read;
    }

    /**
     * @param bool $read
     */
    public function setRead(bool $read): void
    {
        $this->read = $read;
    }

    /**
     * @return string
     */
    public function getCreatedAt(): string
    {
        return $this->createdAt;
    }

    /**
     * @param string $createdAt
     */
    public function setCreatedAt(string $createdAt): void
    {
        $this->createdAt = $createdAt;
    }

    /**
     * @return string
     */
    public function getUpdatedAt(): string
    {
        return $this->updatedAt;
    }

    /**
     * @param string $updatedAt
     */
    public function setUpdatedAt(string $updatedAt): void
    {
        $this->updatedAt = $updatedAt;
    }
}
