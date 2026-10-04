<?php

namespace Tests\Feature;

use App\Services\BackupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class BackupServiceTest extends TestCase
{
    protected bool $authenticate = false;

    private string $databaseFile;

    private string $originalDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDatabase = (string) config('database.connections.sqlite.database');
        $this->databaseFile = storage_path('app/testing-backup.sqlite');
        File::ensureDirectoryExists(dirname($this->databaseFile));

        // SQLite asli agar verifikasi integritas saat restore bermakna.
        touch($this->databaseFile);
        $pdo = new \PDO('sqlite:'.$this->databaseFile);
        $pdo->exec('CREATE TABLE IF NOT EXISTS marker (id INTEGER PRIMARY KEY, value TEXT)');
        $pdo->exec("INSERT INTO marker (value) VALUES ('database-payload')");
        unset($pdo);

        config(['database.connections.sqlite.database' => $this->databaseFile]);
    }

    protected function tearDown(): void
    {
        config(['database.connections.sqlite.database' => $this->originalDatabase]);
        DB::purge();

        File::delete($this->databaseFile);

        parent::tearDown();
    }

    public function test_backup_creates_checksum_and_restore_rejects_corrupt_files(): void
    {
        $service = app(BackupService::class);
        $backup = $service->backup();

        $this->assertFileExists($backup);
        $this->assertFileExists($backup.'.json');

        File::put($backup, 'corrupt');

        $this->expectException(\RuntimeException::class);
        $service->restore($backup);
    }

    public function test_restore_copies_backup_over_database(): void
    {
        $service = app(BackupService::class);
        $backup = $service->backup();

        // Ubah isi database setelah backup dibuat.
        $pdo = new \PDO('sqlite:'.$this->databaseFile);
        $pdo->exec("UPDATE marker SET value = 'changed'");
        unset($pdo);

        $service->restore($backup);

        $pdo = new \PDO('sqlite:'.$this->databaseFile);
        $value = $pdo->query('SELECT value FROM marker')->fetchColumn();
        unset($pdo);

        $this->assertSame('database-payload', $value);
    }

    public function test_list_and_delete_manage_backup_files(): void
    {
        $service = app(BackupService::class);
        $backup = $service->backup();
        $name = basename($backup);

        $listed = collect($service->list())->pluck('name');
        $this->assertTrue($listed->contains($name));

        $service->delete($backup);

        $this->assertFileDoesNotExist($backup);
        $this->assertFileDoesNotExist($backup.'.json');
    }

    public function test_delete_rejects_files_outside_backup_directory(): void
    {
        $service = app(BackupService::class);

        $this->expectException(\RuntimeException::class);
        $service->delete(storage_path('app/not-a-backup.sqlite'));
    }
}
