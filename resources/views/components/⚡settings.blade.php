<?php

use App\Models\AppSetting;
use App\Models\User;
use App\Services\BackupService;
use App\Services\MasterDataService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

new class extends Component
{
    use WithFileUploads;

    public string $warehouseName = '';

    public string $managerName = '';

    public ?string $status = null;

    public ?int $editingOperatorId = null;

    public string $operatorName = '';

    public string $operatorPin = '';

    public string $operatorRole = User::ROLE_OPERATOR;

    public $masterCsv = null;

    /**
     * Middleware route TIDAK ditegakkan pada request update Livewire (hanya
     * Authenticate/Authorize yang persisten), jadi otorisasi admin harus
     * dijalankan ulang di lifecycle komponen.
     */
    public function booted(): void
    {
        $this->authorize('manage-master');
    }

    public function mount(): void
    {
        $this->warehouseName = AppSetting::query()->find('warehouse_name')?->value ?? '';
        $this->managerName = AppSetting::query()->find('manager_name')?->value ?? '';
    }

    public function save(): void
    {
        $validated = $this->validate([
            'warehouseName' => ['required', 'string', 'max:255'],
            'managerName' => ['nullable', 'string', 'max:255'],
        ]);

        AppSetting::query()->updateOrCreate(['key' => 'warehouse_name'], ['value' => trim($validated['warehouseName'])]);
        AppSetting::query()->updateOrCreate(['key' => 'manager_name'], ['value' => trim((string) $validated['managerName'])]);
        $this->status = 'Pengaturan disimpan.';
    }

    public function editOperator(int $operatorId): void
    {
        $operator = User::findOrFail($operatorId);

        $this->editingOperatorId = $operator->id;
        $this->operatorName = $operator->name;
        $this->operatorRole = $operator->role;
        $this->operatorPin = '';
    }

    public function saveOperator(): void
    {
        $this->operatorName = trim($this->operatorName);

        $validated = $this->validate([
            'operatorName' => ['required', 'string', 'max:255'],
            'operatorRole' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_OPERATOR])],
            'operatorPin' => [
                $this->editingOperatorId === null ? 'required' : 'nullable',
                'string',
                'digits_between:4,8',
            ],
        ], attributes: [
            'operatorName' => 'nama operator',
            'operatorRole' => 'peran',
            'operatorPin' => 'PIN',
        ]);

        $operator = $this->editingOperatorId === null
            ? new User
            : User::findOrFail($this->editingOperatorId);

        if ($operator->exists && $operator->isAdmin() && $validated['operatorRole'] !== User::ROLE_ADMIN && $this->isLastAdmin($operator)) {
            $this->addError('operatorRole', 'Tidak dapat menurunkan admin terakhir.');

            return;
        }

        $operator->name = $validated['operatorName'];
        $operator->role = $validated['operatorRole'];

        if (filled($validated['operatorPin'] ?? null)) {
            $operator->pin = $validated['operatorPin'];
        }

        $operator->save();

        $this->resetOperatorForm();
        $this->status = 'Operator disimpan.';
    }

    public function removeOperator(int $operatorId): void
    {
        $operator = User::findOrFail($operatorId);

        if ($operator->id === Auth::id()) {
            $this->addError('operator', 'Tidak dapat menghapus akun yang sedang digunakan.');

            return;
        }

        if ($operator->isAdmin() && $this->isLastAdmin($operator)) {
            $this->addError('operator', 'Tidak dapat menghapus admin terakhir.');

            return;
        }

        $operator->delete();

        $this->resetOperatorForm();
        $this->status = 'Operator dihapus.';
    }

    public function resetOperatorForm(): void
    {
        $this->resetValidation();
        $this->reset('editingOperatorId', 'operatorName', 'operatorPin');
        $this->operatorRole = User::ROLE_OPERATOR;
    }

    public function backup(BackupService $backups): void
    {
        $path = $backups->backup();
        $this->status = 'Backup dibuat: '.basename($path);
    }

    public function restore(BackupService $backups, string $name): void
    {
        try {
            $backups->restore($this->backupPath($name));
        } catch (\RuntimeException $exception) {
            $this->addError('backup', $exception->getMessage());

            return;
        }

        $this->status = 'Restore berhasil dari '.$name.'.';
    }

    public function deleteBackup(BackupService $backups, string $name): void
    {
        try {
            $backups->delete($this->backupPath($name));
        } catch (\RuntimeException $exception) {
            $this->addError('backup', $exception->getMessage());

            return;
        }

        $this->status = 'Backup dihapus.';
    }

    public function restoreLatest(BackupService $backups): void
    {
        $files = collect(glob(storage_path('app/backups/*.sqlite')) ?: [])->sort()->values();

        if ($files->isEmpty()) {
            $this->addError('backup', 'Belum ada file backup.');

            return;
        }

        $this->restore($backups, basename((string) $files->last()));
    }

    public function exportMaster(): StreamedResponse
    {
        return app(MasterDataService::class)->export();
    }

    public function importMaster(MasterDataService $master): void
    {
        $this->validate([
            'masterCsv' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ], attributes: ['masterCsv' => 'file CSV']);

        $result = $master->import((string) $this->masterCsv->get());

        $this->reset('masterCsv');
        $this->status = sprintf(
            'Impor selesai: %d produk, %d lokasi, %d baris dilewati.',
            $result['products'],
            $result['locations'],
            $result['skipped'],
        );
    }

    /** Batasi restore/hapus ke file di dalam folder backup (anti path traversal). */
    protected function backupPath(string $name): string
    {
        if (basename($name) !== $name || ! str_ends_with($name, '.sqlite')) {
            throw new \RuntimeException('Nama file backup tidak valid.');
        }

        return storage_path('app/backups'.DIRECTORY_SEPARATOR.$name);
    }

    protected function isLastAdmin(User $operator): bool
    {
        return User::query()
            ->where('role', User::ROLE_ADMIN)
            ->whereKeyNot($operator->id)
            ->doesntExist();
    }

    public function with(): array
    {
        return [
            'operators' => User::query()->orderBy('name')->get(),
            'backups' => app(BackupService::class)->list(),
        ];
    }
};
?>

<div class="space-y-4">
    <form wire:submit="save" class="space-y-3 rounded-xl bg-white p-4 shadow-sm">
        <label class="block">
            <span class="text-xs font-medium text-slate-600">Nama gudang</span>
            <input wire:model="warehouseName" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
            @error('warehouseName') <span class="mt-1 block text-xs text-red-600">{{ $message }}</span> @enderror
        </label>
        <label class="block">
            <span class="text-xs font-medium text-slate-600">Penanggung jawab</span>
            <input wire:model="managerName" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
        </label>
        <button type="submit" class="w-full rounded-lg bg-slate-900 py-3 text-sm font-semibold text-white">Simpan Pengaturan</button>
    </form>

    <section class="space-y-3 rounded-xl bg-white p-4 shadow-sm">
        <p class="font-semibold text-slate-900">Operator</p>

        <div class="space-y-3">
            <label class="block">
                <span class="text-xs font-medium text-slate-600">Nama</span>
                <input wire:model="operatorName" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                @error('operatorName') <span class="mt-1 block text-xs text-red-600">{{ $message }}</span> @enderror
            </label>
            <div class="grid grid-cols-2 gap-2">
                <label class="block">
                    <span class="text-xs font-medium text-slate-600">PIN (4-8 digit)</span>
                    <input type="password" wire:model="operatorPin" inputmode="numeric" autocomplete="new-password"
                           placeholder="{{ $editingOperatorId ? 'Kosongkan bila tidak diubah' : '' }}"
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm tabular-nums">
                    @error('operatorPin') <span class="mt-1 block text-xs text-red-600">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="text-xs font-medium text-slate-600">Peran</span>
                    <select wire:model="operatorRole" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                        <option value="{{ \App\Models\User::ROLE_OPERATOR }}">Operator</option>
                        <option value="{{ \App\Models\User::ROLE_ADMIN }}">Admin</option>
                    </select>
                    @error('operatorRole') <span class="mt-1 block text-xs text-red-600">{{ $message }}</span> @enderror
                </label>
            </div>
            <div class="flex gap-2">
                <button type="button" wire:click="saveOperator" class="flex-1 rounded-lg bg-slate-900 py-2.5 text-sm font-semibold text-white">
                    {{ $editingOperatorId ? 'Perbarui Operator' : 'Tambah Operator' }}
                </button>
                @if ($editingOperatorId)
                    <button type="button" wire:click="resetOperatorForm" class="rounded-lg bg-slate-100 px-4 text-sm font-medium text-slate-600">Batal</button>
                @endif
            </div>
            @error('operator') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
        </div>

        <div class="space-y-2">
            @foreach ($operators as $operator)
                <div wire:key="operator-{{ $operator->id }}" class="flex items-center gap-2 rounded-lg bg-slate-50 p-2">
                    <button type="button" wire:click="editOperator({{ $operator->id }})" class="min-w-0 flex-1 text-left">
                        <p class="truncate text-sm font-medium text-slate-900">{{ $operator->name }}</p>
                        <p class="text-xs uppercase text-slate-500">{{ $operator->role }}</p>
                    </button>
                    <button type="button" wire:click="removeOperator({{ $operator->id }})" class="shrink-0 rounded-lg bg-red-50 px-3 py-2 text-xs font-semibold text-red-700">Hapus</button>
                </div>
            @endforeach
        </div>
    </section>

    <section class="space-y-3 rounded-xl bg-white p-4 shadow-sm">
        <div class="flex items-center justify-between">
            <p class="font-semibold text-slate-900">Backup &amp; Restore</p>
            <button type="button" wire:click="backup" class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white">Backup Sekarang</button>
        </div>
        <p class="text-xs text-slate-500">Backup otomatis dibuat paling sering sekali per 24 jam saat aplikasi dibuka.</p>

        <div class="space-y-2">
            @forelse ($backups as $backup)
                <div wire:key="backup-{{ $backup['name'] }}" class="flex items-center gap-2 rounded-lg bg-slate-50 p-2">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-xs font-medium text-slate-900">{{ $backup['name'] }}</p>
                        <p class="text-xs text-slate-500">{{ number_format($backup['size'] / 1024, 0) }} KB &middot; {{ $backup['created_at'] }}</p>
                    </div>
                    <button type="button" wire:click="restore('{{ $backup['name'] }}')"
                            wire:confirm="Pulihkan database dari backup ini? Perubahan setelahnya akan hilang."
                            class="shrink-0 rounded-lg bg-slate-200 px-3 py-2 text-xs font-semibold text-slate-700">Restore</button>
                    <button type="button" wire:click="deleteBackup('{{ $backup['name'] }}')"
                            class="shrink-0 rounded-lg bg-red-50 px-3 py-2 text-xs font-semibold text-red-700">Hapus</button>
                </div>
            @empty
                <p class="rounded-lg bg-slate-50 p-3 text-center text-xs text-slate-500">Belum ada backup.</p>
            @endforelse
        </div>
        @error('backup') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
    </section>

    <section class="space-y-3 rounded-xl bg-white p-4 shadow-sm">
        <p class="font-semibold text-slate-900">Master Data</p>
        <button type="button" wire:click="exportMaster" class="w-full rounded-lg bg-slate-100 py-2.5 text-sm font-semibold text-slate-700">Ekspor Produk &amp; Lokasi (CSV)</button>
        <form wire:submit="importMaster" class="space-y-2">
            <input type="file" wire:model="masterCsv" accept=".csv,text/csv"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            @error('masterCsv') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
            <button type="submit" class="w-full rounded-lg bg-slate-900 py-2.5 text-sm font-semibold text-white">Impor CSV</button>
        </form>
        <p class="text-xs text-slate-500">Format sama dengan hasil ekspor. Stok awal hanya diterapkan pada produk baru.</p>
    </section>

    @if ($status)
        <p class="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ $status }}</p>
    @endif
    <p class="text-xs text-slate-500">Versi aplikasi: {{ config('app.version') }}</p>
</div>
