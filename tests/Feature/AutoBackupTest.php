<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Services\BackupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AutoBackupTest extends TestCase
{
    protected bool $authenticate = false;

    private string $databaseFile;

    private string $originalDatabase;

    /** @var array<int, string> */
    private array $existingBackups = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDatabase = (string) config('database.connections.sqlite.database');
        $this->databaseFile = storage_path('app/testing-autobackup.sqlite');

        File::delete($this->databaseFile);
        touch($this->databaseFile);

        config(['database.connections.sqlite.database' => $this->databaseFile]);
        DB::purge();

        $this->artisan('migrate', ['--force' => true])->run();

        $this->existingBackups = glob($this->backupDirectory().DIRECTORY_SEPARATOR.'*.sqlite') ?: [];
    }

    protected function tearDown(): void
    {
        foreach (glob($this->backupDirectory().DIRECTORY_SEPARATOR.'*.sqlite*') ?: [] as $file) {
            if (! in_array($file, $this->existingBackups, true)) {
                File::delete($file);
            }
        }

        config(['database.connections.sqlite.database' => $this->originalDatabase]);
        DB::purge();

        File::delete($this->databaseFile);

        parent::tearDown();
    }

    public function test_auto_backup_runs_then_skips_within_same_day(): void
    {
        $service = app(BackupService::class);

        $first = $service->autoBackupIfDue();

        $this->assertNotNull($first);
        $this->assertFileExists($first);

        // Dalam 24 jam berikutnya, backup otomatis dilewati.
        $this->assertNull($service->autoBackupIfDue());
    }

    public function test_auto_backup_runs_again_after_a_day(): void
    {
        $service = app(BackupService::class);

        $service->autoBackupIfDue();

        // Mundurkan penanda terakhir ke dua hari lalu.
        AppSetting::query()
            ->where('key', BackupService::LAST_AUTO_KEY)
            ->update(['value' => now()->subDays(2)->toIso8601String()]);

        $second = $service->autoBackupIfDue();

        $this->assertNotNull($second, 'Backup otomatis harus berjalan lagi setelah 24 jam.');
        $this->assertFileExists($second);
    }

    private function backupDirectory(): string
    {
        return storage_path('app/backups');
    }
}
