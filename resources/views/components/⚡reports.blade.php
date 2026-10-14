<?php

use App\Models\Product;
use App\Models\StockMovement;
use App\Services\DocumentReportService;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

new class extends Component
{
    public string $dateFrom = '';

    public string $dateTo = '';

    public ?int $cardProductId = null;

    public function mount(): void
    {
        $this->dateFrom = now()->startOfMonth()->toDateString();
        $this->dateTo = now()->toDateString();
    }

    public function export(): StreamedResponse
    {
        $query = StockMovement::query()->with('product')->latest('id');

        if ($this->dateFrom !== '') {
            $query->whereDate('created_at', '>=', $this->dateFrom);
        }

        if ($this->dateTo !== '') {
            $query->whereDate('created_at', '<=', $this->dateTo);
        }

        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['tanggal', 'produk', 'jenis', 'delta', 'sebelum', 'sesudah', 'catatan']);

            // chunkById menjaga penggunaan memori tetap rata pada data besar.
            foreach ($query->chunkById(500) as $movements) {
                foreach ($movements as $movement) {
                    fputcsv($handle, [
                        $movement->created_at?->toDateTimeString(),
                        $movement->product?->name,
                        $movement->type,
                        $movement->quantity,
                        $movement->stock_before,
                        $movement->stock_after,
                        $movement->note,
                    ]);
                }
            }

            fclose($handle);
        }, 'laporan-mutasi.csv');
    }

    /** Kartu stok satu produk: stok awal, mutasi rentang, stok akhir. */
    #[Computed]
    public function stockCard(): ?array
    {
        if ($this->cardProductId === null) {
            return null;
        }

        $product = Product::with('location')->find($this->cardProductId);

        if (! $product) {
            return null;
        }

        $beforeRange = StockMovement::query()->where('product_id', $product->id);

        if ($this->dateFrom !== '') {
            $beforeRange->whereDate('created_at', '<', $this->dateFrom);
        } else {
            $beforeRange->whereRaw('1 = 0');
        }

        $opening = $beforeRange->latest('id')->value('stock_after') ?? 0;

        $movements = StockMovement::query()
            ->where('product_id', $product->id)
            ->when($this->dateFrom !== '', fn ($query) => $query->whereDate('created_at', '>=', $this->dateFrom))
            ->when($this->dateTo !== '', fn ($query) => $query->whereDate('created_at', '<=', $this->dateTo))
            ->orderBy('id')
            ->get();

        return [
            'product' => $product,
            'opening' => (int) $opening,
            'movements' => $movements,
            'closing' => (int) $opening + (int) $movements->sum('quantity'),
        ];
    }

    public function exportDocumentRecap(): StreamedResponse
    {
        return app(DocumentReportService::class)->export($this->dateFrom, $this->dateTo);
    }

    /** Rekap dokumen terposting per supplier dan per tujuan. */
    #[Computed]
    public function documentRecaps(): array
    {
        $reports = app(DocumentReportService::class);

        return [
            'suppliers' => $reports->bySupplier($this->dateFrom, $this->dateTo),
            'destinations' => $reports->byDestination($this->dateFrom, $this->dateTo),
        ];
    }

    public function with(): array
    {
        $lowStock = Product::query()
            ->whereNull('archived_at')
            ->where('min_stock', '>', 0)
            ->whereColumn('stock', '<=', 'min_stock')
            ->orderBy('name')
            ->get();

        $stockByUnit = Product::query()
            ->whereNull('archived_at')
            ->selectRaw('unit, SUM(stock) as total_stock')
            ->groupBy('unit')
            ->orderBy('unit')
            ->pluck('total_stock', 'unit');

        $products = Product::query()->orderBy('name')->get(['id', 'name']);

        return compact('lowStock', 'stockByUnit', 'products');
    }
};
?>

<div class="space-y-4">
    <section class="rounded-xl bg-white p-4 shadow-sm">
        <h2 class="text-sm font-semibold">Stok per satuan</h2>
        <div class="mt-2 flex flex-wrap gap-2">
            @forelse ($stockByUnit as $unit => $total)
                <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-medium">{{ $total }} {{ $unit }}</span>
            @empty
                <p class="text-sm text-slate-500">Belum ada stok.</p>
            @endforelse
        </div>
    </section>

    <section class="rounded-xl bg-white p-4 shadow-sm">
        <h2 class="text-sm font-semibold">Stok menipis</h2>
        <div class="mt-2 space-y-2">
            @forelse ($lowStock as $product)
                <p class="text-sm">{{ $product->name }}: {{ $product->stock }} / min {{ $product->min_stock }} {{ $product->unit }}</p>
            @empty
                <p class="text-sm text-emerald-700">Tidak ada stok menipis.</p>
            @endforelse
        </div>
    </section>

    <form wire:submit="export" class="space-y-2 rounded-xl bg-white p-4 shadow-sm">
        <h2 class="text-sm font-semibold">Ekspor mutasi CSV</h2>
        <div class="grid grid-cols-2 gap-2">
            <input type="date" wire:model="dateFrom" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
            <input type="date" wire:model="dateTo" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>
        <button type="submit" class="w-full rounded-lg bg-slate-900 py-3 text-sm font-semibold text-white">Unduh CSV</button>
    </form>

    <section class="space-y-3 rounded-xl bg-white p-4 shadow-sm">
        <h2 class="text-sm font-semibold">Rekap dokumen terposting</h2>
        <div class="grid grid-cols-2 gap-2">
            <input type="date" wire:model.live="dateFrom" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
            <input type="date" wire:model.live="dateTo" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        @php($recaps = $this->documentRecaps)

        <div class="space-y-1">
            <p class="text-xs font-medium text-slate-500">Penerimaan per supplier</p>
            @forelse ($recaps['suppliers'] as $row)
                <div wire:key="recap-supplier-{{ $row['label'] }}" class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 p-2 text-sm">
                    <span class="min-w-0 flex-1 truncate text-slate-700">{{ $row['label'] }}</span>
                    <span class="shrink-0 text-xs text-slate-500">{{ $row['documents'] }} dok</span>
                    <span class="shrink-0 font-semibold tabular-nums text-slate-900">{{ $row['quantity'] }}</span>
                </div>
            @empty
                <p class="text-xs text-slate-500">Belum ada penerimaan terposting.</p>
            @endforelse
        </div>

        <div class="space-y-1">
            <p class="text-xs font-medium text-slate-500">Pengeluaran per tujuan</p>
            @forelse ($recaps['destinations'] as $row)
                <div wire:key="recap-destination-{{ $row['label'] }}" class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 p-2 text-sm">
                    <span class="min-w-0 flex-1 truncate text-slate-700">{{ $row['label'] }}</span>
                    <span class="shrink-0 text-xs text-slate-500">{{ $row['documents'] }} dok</span>
                    <span class="shrink-0 font-semibold tabular-nums text-slate-900">{{ $row['quantity'] }}</span>
                </div>
            @empty
                <p class="text-xs text-slate-500">Belum ada pengeluaran terposting.</p>
            @endforelse
        </div>

        <button type="button" wire:click="exportDocumentRecap" class="w-full rounded-lg bg-slate-100 py-2.5 text-sm font-semibold text-slate-700">
            Unduh Rekap CSV
        </button>
    </section>

    <section class="space-y-3 rounded-xl bg-white p-4 shadow-sm">
        <h2 class="text-sm font-semibold">Kartu stok</h2>
        <div class="grid grid-cols-2 gap-2">
            <select wire:model.live="cardProductId" class="col-span-2 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                <option value="">Pilih produk</option>
                @foreach ($products as $product)
                    <option wire:key="card-product-{{ $product->id }}" value="{{ $product->id }}">{{ $product->name }}</option>
                @endforeach
            </select>
            <input type="date" wire:model.live="dateFrom" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
            <input type="date" wire:model.live="dateTo" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        @php($card = $this->stockCard)
        @if ($card)
            <div class="grid grid-cols-2 gap-2 text-sm">
                <p class="rounded-lg bg-slate-100 px-3 py-2">Stok awal: <span class="font-semibold tabular-nums">{{ $card['opening'] }}</span></p>
                <p class="rounded-lg bg-slate-100 px-3 py-2">Stok akhir: <span class="font-semibold tabular-nums">{{ $card['closing'] }}</span></p>
            </div>
            <div class="space-y-1">
                @forelse ($card['movements'] as $movement)
                    <div wire:key="card-movement-{{ $movement->id }}" class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 p-2 text-xs">
                        <span class="text-slate-500">{{ $movement->created_at->format('d M H:i') }}</span>
                        <span class="min-w-0 flex-1 truncate text-slate-600">{{ $movement->note ?? ucfirst($movement->type) }}</span>
                        <span @class([
                            'font-semibold tabular-nums',
                            'text-emerald-600' => $movement->quantity > 0,
                            'text-red-600' => $movement->quantity < 0,
                            'text-slate-600' => $movement->quantity === 0,
                        ])>{{ $movement->quantity > 0 ? '+' : '' }}{{ $movement->quantity }}</span>
                    </div>
                @empty
                    <p class="text-xs text-slate-500">Tidak ada mutasi pada rentang ini.</p>
                @endforelse
            </div>
        @else
            <p class="text-xs text-slate-500">Pilih produk untuk melihat kartu stok periode terpilih.</p>
        @endif
    </section>
</div>
