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
}
