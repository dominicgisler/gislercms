<?php

use GislerCMS\Controller\Admin\Misc\System\BackupController;
use GislerCMS\Helper\FileSystemHelper;
use PHPUnit\Framework\TestCase;

final class BackupControllerTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/gcms-backup-test-' . uniqid();
        mkdir($this->root . '/' . BackupController::BACKUP_FOLDER, 0755, true);
    }

    protected function tearDown(): void
    {
        FileSystemHelper::remove($this->root);
    }

    public function testGetBackupsParsesAnyVersionSortedOldestFirst(): void
    {
        foreach ([
            'backup-v1.4.10-1700000300.zip',
            'backup-dev-latest-1700000100.zip',
            'backup-v2.0.0-rc.1-1700000400.zip',
            'backup-v1.4.7-1700000200.zip',
        ] as $file) {
            touch($this->root . '/' . BackupController::BACKUP_FOLDER . '/' . $file);
        }

        $backups = BackupController::getBackups($this->root, false);

        $this->assertSame(
            [['dev-latest', '1700000100'], ['v1.4.7', '1700000200'], ['v1.4.10', '1700000300'], ['v2.0.0-rc.1', '1700000400']],
            array_map(fn($b) => [$b['version'], $b['timestamp']], $backups)
        );
    }

    public function testIsBackupFileOnlyAcceptsExistingBackups(): void
    {
        $folder = $this->root . '/' . BackupController::BACKUP_FOLDER;
        touch($folder . '/backup-v1.4.10-1700000300.zip');
        touch($folder . '/notes.txt');
        mkdir($this->root . '/config');
        touch($this->root . '/config/local.php');

        $this->assertTrue(BackupController::isBackupFile($this->root, 'backup-v1.4.10-1700000300.zip'));
        $this->assertFalse(BackupController::isBackupFile($this->root, 'backup-v1.4.10-1700000301.zip'));
        $this->assertFalse(BackupController::isBackupFile($this->root, 'notes.txt'));
        $this->assertFalse(BackupController::isBackupFile($this->root, '../config/local.php'));
        $this->assertFalse(BackupController::isBackupFile($this->root, ''));
    }
}
