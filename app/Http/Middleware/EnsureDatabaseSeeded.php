<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\BackupService;
use Closure;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDatabaseSeeded
{
    /**
     * Seed data awal (dev) dan jalankan backup otomatis berkala.
     *
     * NativePHP menggunakan SAPI `embed` untuk artisan dan HTTP, sehingga
     * AppServiceProvider::boot() hanya jalan sekali saat startup (sebelum
     * request masuk). Middleware ini berjalan pada tiap HTTP request; static
     * $checked membuatnya hanya berjalan satu kali per process lifetime.
     */
    public function handle(Request $request, Closure $next): Response
    {
        static $checked = false;

        if ($checked) {
            return $next($request);
        }

        $checked = true;

        if (app()->environment('local', 'testing')) {
            try {
                if (User::query()->whereNotNull('pin')->doesntExist()) {
                    (new DatabaseSeeder)->run();
                }
            } catch (\Throwable) {
                // Tabel belum ada atau error lain — jangan crash request.
            }
        }

        try {
            app(BackupService::class)->autoBackupIfDue();
        } catch (\Throwable) {
            // Backup otomatis bersifat best-effort.
        }

        return $next($request);
    }
}
