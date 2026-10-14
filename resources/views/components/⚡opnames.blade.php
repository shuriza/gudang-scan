<?php

use App\Exceptions\StockException;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockOpname;
use App\Services\StockOpnameService;
use App\Services\StockService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public string $number = '';
    public ?int $locationId = null;
    public array $counts = [];
    public array $scanBarcode = [];
    public ?string $status = null;
    public ?string $scanMessage = null;

    public function startSession(): void
    {
        $validated = $this->validate([
            'number' => ['required', 'string', 'max:64', 'unique:stock_opnames,number'],
            'locationId' => ['nullable', 'integer', 'exists:locations,id'],
        ]);

        $opname = StockOpname::create([
            'number' => trim($validated['number']),
            'status' => StockOpname::STATUS_DRAFT,
            'user_id' => Auth::id(),
            'location_id' => $validated['locationId'] ?? null,
        ]);

        Product::query()
            ->whereNull('archived_at')
            ->when($opname->location_id !== null, fn ($query) => $query->where('location_id', $opname->location_id))
            ->orderBy('name')
            ->each(function (Product $product) use ($opname): void {
                $opname->items()->create([
                    'product_id' => $product->id,
                    'system_stock' => $product->stock,
                ]);
            });

        $this->reset('number');
        $this->locationId = null;
        $this->status = 'Sesi opname dibuat. Isi stok fisik, lalu finalisasi.';
    }

    public function saveCounts(int $opnameId): void
    {
        $opname = StockOpname::with('items')->findOrFail($opnameId);

        foreach ($opname->items as $item) {
            $counted = $this->counts[$item->id] ?? null;

            if ($counted === null || $counted === '') {
                continue;
            }

            $item->forceFill(['counted_stock' => (int) $counted])->save();
        }

        $this->status = 'Hitungan fisik disimpan.';
    }

    /** Barcode dari input manual pada sesi tertentu. */
    public function scanInto(int $opnameId): void
    {
        $barcode = trim($this->scanBarcode[$opnameId] ?? '');

        if ($barcode === '') {
            $this->addError('scanBarcode', 'Masukkan barcode terlebih dahulu.');

            return;
        }

        $opname = StockOpname::findOrFail($opnameId);
        $this->recordCount($opname, $barcode);
        $this->scanBarcode[$opnameId] = '';
    }

    /** Barcode dari scanner HID/Bluetooth: masuk ke sesi draft terbaru. */
    #[On('barcode-scanned')]
    public function handleHidScan(string $code): void
    {
        $opname = StockOpname::query()
            ->where('status', StockOpname::STATUS_DRAFT)
            ->latest('id')
            ->first();

        if (! $opname) {
            $this->addError('scanBarcode', 'Belum ada sesi opname draft. Buat sesi sebelum memindai.');

            return;
        }

        $this->recordCount($opname, $code);
    }

    /** Tambah satu hasil hitung untuk produk dengan barcode tersebut. */
    protected function recordCount(StockOpname $opname, string $barcode): void
    {
        $this->resetErrorBag('scanBarcode');

        if ($opname->status !== StockOpname::STATUS_DRAFT) {
            $this->addError('scanBarcode', 'Sesi ini sudah difinalisasi.');

            return;
        }

        $product = Product::query()->where('barcode', trim($barcode))->first();

        if (! $product) {
            $this->addError('scanBarcode', "Barcode {$barcode} tidak terdaftar.");

            return;
        }

        $item = $opname->items()->where('product_id', $product->id)->first();

        if (! $item) {
            $this->addError('scanBarcode', "{$product->name} tidak termasuk dalam sesi ini.");

            return;
        }

        $counted = (int) ($item->counted_stock ?? 0) + 1;
        $item->forceFill(['counted_stock' => $counted])->save();
        $this->counts[$item->id] = $counted;
        $this->scanMessage = "{$product->name}: {$counted} {$product->unit}";
    }

    public function finalize(int $opnameId, StockOpnameService $opnames, StockService $stock): void
    {
        $opname = StockOpname::findOrFail($opnameId);
        $this->saveCounts($opnameId);

        try {
            $opnames->finalize($opname, $stock);
        } catch (StockException $exception) {
            $this->addError('opname', $exception->getMessage());

            return;
        }

        $this->status = 'Opname berhasil difinalisasi.';
    }

    public function with(): array
    {
        return [
            'opnames' => StockOpname::query()->with(['items.product', 'user', 'location'])->latest('id')->get(),
            'locations' => Location::query()->whereNull('archived_at')->orderBy('code')->get(['id', 'code', 'name']),
        ];
    }
};
?>

<div class="space-y-4">
    <form wire:submit="startSession" class="space-y-2 rounded-xl bg-white p-4 shadow-sm">
        <input wire:model="number" placeholder="Nomor opname" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
        @error('number') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
        <select wire:model="locationId" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
            <option value="">Semua lokasi</option>
            @foreach ($locations as $location)
                <option wire:key="opname-location-{{ $location->id }}" value="{{ $location->id }}">{{ $location->code }} — {{ $location->name }}</option>
            @endforeach
        </select>
        <p class="text-xs text-slate-500">Pilih satu lokasi untuk opname sebagian, atau biarkan kosong untuk semua produk aktif.</p>
        <button type="submit" class="w-full rounded-lg bg-slate-900 py-3 text-sm font-semibold text-white">Buat Sesi Opname</button>
    </form>

    @if ($status)
        <p class="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ $status }}</p>
    @endif
    @if ($scanMessage)
        <p class="rounded-lg bg-slate-100 px-3 py-2 text-sm text-slate-700">Terhitung — {{ $scanMessage }}</p>
    @endif
    @error('scanBarcode') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
    @error('opname') <p class="text-xs text-red-600">{{ $message }}</p> @enderror

    @foreach ($opnames as $opname)
        <section wire:key="opname-{{ $opname->id }}" class="space-y-2 rounded-xl bg-white p-4 shadow-sm">
            <div class="flex items-center justify-between gap-2">
                <p class="font-semibold">{{ $opname->number }}</p>
                <p class="text-xs uppercase text-slate-500">{{ $opname->status }}</p>
            </div>
            <p class="text-xs text-slate-500">Operator: {{ $opname->user?->name ?? 'Tidak diketahui' }} &middot; Lokasi: {{ $opname->location?->code ?? 'Semua' }}</p>
            @foreach ($opname->items as $item)
                <label wire:key="opname-item-{{ $item->id }}" class="flex items-center gap-2">
                    <span class="min-w-0 flex-1 truncate text-sm">{{ $item->product?->name }} (sistem {{ $item->system_stock }})</span>
                    <input type="number" min="0" wire:model="counts.{{ $item->id }}" @disabled($opname->status !== 'draft') class="w-24 rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
                </label>
            @endforeach
            @if ($opname->status === 'draft')
                <div class="flex gap-2">
                    <input type="text" wire:model="scanBarcode.{{ $opname->id }}" inputmode="numeric" placeholder="Scan barcode"
                           class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <button type="button" wire:click="scanInto({{ $opname->id }})"
                            class="rounded-lg bg-slate-200 px-3 text-sm font-medium">Hitung</button>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <button type="button" wire:click="saveCounts({{ $opname->id }})" class="rounded-lg bg-slate-100 py-2 text-sm font-medium">Simpan Draft</button>
                    <button type="button" wire:click="finalize({{ $opname->id }})" class="rounded-lg bg-emerald-600 py-2 text-sm font-semibold text-white">Finalisasi</button>
                </div>
            @endif
        </section>
    @endforeach
</div>
