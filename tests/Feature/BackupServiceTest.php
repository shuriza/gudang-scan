<?php

namespace Tests\Feature;

use App\Services\BackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class BackupServiceTest extends TestCase
{
    use RefreshDatabase;

    private string $databaseFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->databaseFile = storage_path('app/testing-backup.sqlite');
        File::ensureDirectoryExists(dirname($this->databaseFile));
        File::put($this->databaseFile, 'database-payload');

        config(['database.connections.sqlite.database' => $this->databaseFile]);
    }

    protected function tearDown(): void
    {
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

        File::put($this->databaseFile, 'changed');

        $service->restore($backup);

        $this->assertSame('database-payload', File::get($this->databaseFile));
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
