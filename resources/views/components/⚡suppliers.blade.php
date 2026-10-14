<?php

use App\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

new class extends Component
{
    public ?int $editingSupplierId = null;

    public string $name = '';

    public string $phone = '';

    public string $notes = '';

    public bool $showArchived = false;

    public ?string $success = null;

    public function editSupplier(int $supplierId): void
    {
        $supplier = Supplier::findOrFail($supplierId);
        $this->editingSupplierId = $supplier->id;
        $this->name = $supplier->name;
        $this->phone = $supplier->phone ?? '';
        $this->notes = $supplier->notes ?? '';
        $this->success = null;
    }

    public function saveSupplier(): void
    {
        $this->authorize('manage-master');

        $this->name = trim($this->name);
        $this->phone = trim($this->phone);
        $this->notes = trim($this->notes);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], attributes: ['name' => 'nama supplier', 'phone' => 'telepon', 'notes' => 'catatan']);

        $supplier = $this->editingSupplierId === null
            ? new Supplier
            : Supplier::whereNull('archived_at')->findOrFail($this->editingSupplierId);
        $supplier->fill([
            'name' => $validated['name'],
            'phone' => $validated['phone'] ?: null,
            'notes' => $validated['notes'] ?: null,
        ])->save();

        $this->resetForm();
        $this->success = 'Supplier berhasil disimpan.';
    }

    public function archiveSupplier(int $supplierId): void
    {
        $this->authorize('manage-master');

        $archived = DB::transaction(function () use ($supplierId): bool {
            $supplier = Supplier::lockForUpdate()->findOrFail($supplierId);
            $documentsCount = $supplier->documents()->count();

            if ($documentsCount > 0) {
                $this->addError('archive', 'Supplier masih dipakai dokumen dan tidak dapat diarsipkan.');

                return false;
            }

            $supplier->forceFill(['archived_at' => now()])->save();

            return true;
        });

        if (! $archived) {
            return;
        }

        $this->success = 'Supplier berhasil diarsipkan.';
    }

    public function restoreSupplier(int $supplierId): void
    {
        $this->authorize('manage-master');

        $restored = Supplier::whereKey($supplierId)->whereNotNull('archived_at')->update(['archived_at' => null]);

        if ($restored > 0) {
            $this->success = 'Supplier berhasil diaktifkan kembali.';
        }
    }

    public function resetForm(): void
    {
        $this->resetValidation();
        $this->reset('editingSupplierId', 'name', 'phone', 'notes');
    }

    public function with(): array
    {
        return [
            'suppliers' => Supplier::query()
                ->withCount('documents')
                ->when($this->showArchived, fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->whereNull('archived_at'))
                ->orderBy('name')
                ->get(),
        ];
    }
};
?>

<div class="space-y-4">
    @can('manage-master')
        <form wire:submit="saveSupplier" class="space-y-3 rounded-xl bg-white p-4 shadow-sm">
            <p class="font-semibold text-slate-900">{{ $editingSupplierId ? 'Edit Supplier' : 'Tambah Supplier' }}</p>
            <label class="block">
                <span class="text-xs font-medium text-slate-600">Nama</span>
                <input type="text" wire:model="name" placeholder="Supplier Utama"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-slate-900 focus:outline-none">
                @error('name') <span class="mt-1 block text-xs text-red-600">{{ $message }}</span> @enderror
            </label>
            <div class="grid grid-cols-2 gap-2">
                <label class="block">
                    <span class="text-xs font-medium text-slate-600">Telepon</span>
                    <input type="text" wire:model="phone" inputmode="tel" placeholder="0812..."
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-slate-900 focus:outline-none">
                    @error('phone') <span class="mt-1 block text-xs text-red-600">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="text-xs font-medium text-slate-600">Catatan</span>
                    <input type="text" wire:model="notes" placeholder="Opsional"
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-slate-900 focus:outline-none">
                    @error('notes') <span class="mt-1 block text-xs text-red-600">{{ $message }}</span> @enderror
                </label>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="flex-1 rounded-lg bg-slate-900 py-2.5 text-sm font-semibold text-white">Simpan Supplier</button>
                @if ($editingSupplierId)
                    <button type="button" wire:click="resetForm" class="rounded-lg bg-slate-100 px-4 text-sm font-medium text-slate-600">Batal</button>
                @endif
            </div>
            @error('archive') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
        </form>
    @endcan

    @if ($success)
        <p class="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ $success }}</p>
    @endif

    <label class="flex items-center gap-2 text-sm text-slate-600">
        <input type="checkbox" wire:model.live="showArchived" class="size-4 rounded border-slate-300">
        Supplier diarsipkan
    </label>

    <div class="space-y-2">
        @forelse ($suppliers as $supplier)
            <div wire:key="supplier-{{ $supplier->id }}" class="flex items-center gap-2 rounded-xl bg-white p-3 shadow-sm">
                <button type="button" wire:click="editSupplier({{ $supplier->id }})" @disabled($supplier->archived_at !== null) class="min-w-0 flex-1 text-left disabled:opacity-60">
                    <p class="truncate text-sm font-semibold text-slate-900">{{ $supplier->name }}</p>
                    <p class="truncate text-xs text-slate-500">
                        {{ $supplier->phone ?: 'Tanpa telepon' }} &middot; {{ $supplier->documents_count }} dokumen
                    </p>
                </button>
                @can('manage-master')
                    @if ($supplier->archived_at !== null)
                        <button type="button" wire:click="restoreSupplier({{ $supplier->id }})" class="shrink-0 rounded-lg bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-700">Aktifkan</button>
                    @else
                        <button type="button" wire:click="archiveSupplier({{ $supplier->id }})" class="shrink-0 rounded-lg bg-red-50 px-3 py-2 text-xs font-semibold text-red-700">Arsipkan</button>
                    @endif
                @endcan
            </div>
        @empty
            <p class="rounded-xl bg-white p-5 text-center text-sm text-slate-500">Belum ada supplier.</p>
        @endforelse
    </div>
</div>
