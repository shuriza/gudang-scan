<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

class BackupService
{
    /** Nama file backup terbaru yang dipakai untuk backup otomatis berkala. */
    public const LAST_AUTO_KEY = 'backup_last_auto_at';

    public function backup(): string
    {
        $source = $this->sourcePath();

        if (! File::exists($source)) {
            throw new RuntimeException('Database SQLite tidak ditemukan.');
        }

        $directory = $this->directory();
        File::ensureDirectoryExists($directory);

        $destination = $directory.DIRECTORY_SEPARATOR.'gudang-scan-'.now()->format('YmdHis').'-'.Str::lower(Str::random(4)).'.sqlite';
        File::copy($source, $destination);

        $payload = [
            'version' => config('app.version', '1'),
            'created_at' => now()->toIso8601String(),
            'checksum' => hash_file('sha256', $destination),
        ];
        File::put($destination.'.json', json_encode($payload, JSON_PRETTY_PRINT));

        return $destination;
    }

    public function restore(string $backupPath): void
    {
        $metadataPath = $backupPath.'.json';

        if (! File::exists($backupPath) || ! File::exists($metadataPath)) {
            throw new RuntimeException('File backup tidak lengkap.');
        }

        $metadata = json_decode(File::get($metadataPath), true);
        $checksum = $metadata['checksum'] ?? null;

        if (! is_string($checksum) || hash_file('sha256', $backupPath) !== $checksum) {
            throw new RuntimeException('Checksum backup tidak valid.');
        }

        // Amankan kondisi saat ini sebelum menimpa database.
        $this->backup();
        File::copy($backupPath, $this->sourcePath());

        // Koneksi membuka file lama; paksa sambung ulang lalu verifikasi.
        DB::purge();
        $this->assertIntegrity();
    }

    /**
     * Pastikan file SQLite hasil restore tidak rusak.
     */
    protected function assertIntegrity(): void
    {
        $result = DB::selectOne('PRAGMA integrity_check');
        $status = is_object($result) ? ($result->integrity_check ?? null) : null;

        if ($status !== 'ok') {
            throw new RuntimeException('Database hasil restore rusak: '.($status ?? 'tidak diketahui'));
        }
    }

    /**
     * Daftar backup terbaru lebih dulu.
     *
     * @return array<int, array{path: string, name: string, size: int, created_at: string|null}>
     */
    public function list(): array
    {
        $files = glob($this->directory().DIRECTORY_SEPARATOR.'*.sqlite') ?: [];

        return collect($files)
            ->filter(fn (string $path): bool => File::exists($path.'.json'))
            ->map(function (string $path): array {
                $metadata = json_decode((string) File::get($path.'.json'), true);

                return [
                    'path' => $path,
                    'name' => basename($path),
                    'size' => File::size($path),
                    'created_at' => $metadata['created_at'] ?? null,
                ];
            })
            ->sortByDesc('name')
            ->values()
            ->all();
    }

    public function delete(string $backupPath): void
    {
        if (! $this->isManaged($backupPath)) {
            throw new RuntimeException('File backup tidak dikenal.');
        }

        File::delete([$backupPath, $backupPath.'.json']);
    }

    /** Backup otomatis paling sering sekali per 24 jam. */
    public function autoBackupIfDue(): ?string
    {
        $last = AppSetting::query()->find(self::LAST_AUTO_KEY)?->value;

        if ($last !== null && Carbon::parse($last)->diffInHours(now(), true) < 24) {
            return null;
        }

        $path = $this->backup();

        AppSetting::query()->updateOrCreate(
            ['key' => self::LAST_AUTO_KEY],
            ['value' => now()->toIso8601String()],
        );

        return $path;
    }

    protected function directory(): string
    {
        return storage_path('app/backups');
    }

    /** Lokasi file SQLite yang sedang dipakai koneksi default. */
    protected function sourcePath(): string
    {
        $database = (string) config('database.connections.'.config('database.default').'.database');

        if ($database === '' || $database === ':memory:') {
            throw new RuntimeException('Backup hanya tersedia untuk database SQLite berbasis file.');
        }

        return $database;
    }

    protected function isManaged(string $path): bool
    {
        $directory = realpath($this->directory());
        $candidate = realpath($path);

        return $directory !== false
            && $candidate !== false
            && str_starts_with($candidate, $directory)
            && str_ends_with($candidate, '.sqlite');
    }
}
