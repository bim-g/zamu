<?php

namespace Wepesi\Zamu\Tests;

use Wepesi\Zamu\Database;

/**
 * Gives each test its own SQLite file in the system temp directory and
 * deletes it afterwards.
 */
trait TempDatabase
{
    private string $dbPath = '';

    private function createDatabase(): Database
    {
        $this->dbPath = tempnam(sys_get_temp_dir(), 'zamu-test-');
        return new Database($this->dbPath);
    }

    private function deleteDatabase(): void
    {
        if ($this->dbPath !== '' && is_file($this->dbPath)) {
            // Let PDO release the file first (Windows keeps it locked otherwise).
            gc_collect_cycles();
            @unlink($this->dbPath);
        }
        $this->dbPath = '';
    }
}
