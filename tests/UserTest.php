<?php

use GislerCMS\Model\User;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    private PDO $pdo;
    private User $sessionUser;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->exec('
            CREATE TABLE cms__user (
                user_id INTEGER PRIMARY KEY, username TEXT, firstname TEXT, lastname TEXT, email TEXT, password TEXT,
                locale TEXT, failed_logins INTEGER, locked INTEGER, reset_key TEXT, last_login TEXT, last_activity TEXT,
                created_at TEXT, updated_at TEXT
            )
        ');
        $this->pdo->exec("
            INSERT INTO cms__user VALUES
                (1, 'admin', NULL, NULL, 'admin@example.com', 'hash-1', 'de', 0, 0, NULL, NULL, NULL, '', ''),
                (2, 'editor', NULL, NULL, 'editor@example.com', 'hash-2', 'de', 0, 0, NULL, NULL, NULL, '', '')
        ");
        $this->sessionUser = new User(2, 'editor', '', '', 'editor@example.com', 'hash-2', 'de');
    }

    public function testSessionUserIsValid(): void
    {
        $this->assertTrue(User::sessionUserIsValid($this->sessionUser, $this->pdo));
    }

    public function testSessionUserIsValidIgnoresUnrelatedChanges(): void
    {
        $this->pdo->exec("UPDATE cms__user SET last_activity = '2026-01-01 00:00:00', firstname = 'Ed' WHERE user_id = 2");
        $this->assertTrue(User::sessionUserIsValid($this->sessionUser, $this->pdo));
    }

    public function testSessionUserIsInvalidAfterDeletion(): void
    {
        $this->pdo->exec('DELETE FROM cms__user WHERE user_id = 2');
        $this->assertFalse(User::sessionUserIsValid($this->sessionUser, $this->pdo));
    }

    public function testSessionUserIsInvalidWhenLocked(): void
    {
        $this->pdo->exec('UPDATE cms__user SET locked = 1 WHERE user_id = 2');
        $this->assertFalse(User::sessionUserIsValid($this->sessionUser, $this->pdo));
    }

    public function testSessionUserIsInvalidAfterPasswordChange(): void
    {
        $this->pdo->exec("UPDATE cms__user SET password = 'hash-3' WHERE user_id = 2");
        $this->assertFalse(User::sessionUserIsValid($this->sessionUser, $this->pdo));
    }

    public function testSessionUserIsInvalidWhenUsernameWasReused(): void
    {
        $this->pdo->exec('UPDATE cms__user SET user_id = 3 WHERE user_id = 2');
        $this->assertFalse(User::sessionUserIsValid($this->sessionUser, $this->pdo));
    }

    public function testEmptySessionUserIsInvalid(): void
    {
        $this->assertFalse(User::sessionUserIsValid(new User(), $this->pdo));
    }
}
