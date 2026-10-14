<?php

use App\Models\StockAlert;
use App\Services\RestockService;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

new class extends Component
{
    public ?string $status = null;

    public function exportRestock(): StreamedResponse
    {
        return app(RestockService::class)->export();
    }

    public function createDraft(RestockService $restock): void
    {
        $document = $restock->createDraft();

        if ($document === null) {
            $this->addError('restock', 'Tidak ada produk yang perlu direstock.');

            return;
        }

        $this->status = "Draft penerimaan {$document->number} dibuat dengan {$document->items()->count()} item.";
    }

    public function with(): array
    {
        return [
            'alerts' => StockAlert::query()
                ->with('product')
                ->where('status', StockAlert::STATUS_OPEN)
                ->latest('id')
                ->get(),
            'recommendations' => app(RestockService::class)->recommendations(),
        ];
    }
};
?>

<div class="space-y-3">
    <p class="text-sm text-slate-600">Alert terbuka hanya dibuat sekali per produk sampai stok pulih.</p>

    @forelse ($alerts as $alert)
        <a href="{{ route('products.show', $alert->product) }}" wire:key="alert-{{ $alert->id }}" class="block rounded-xl bg-white p-3 shadow-sm">
            <p class="font-medium text-slate-900">{{ $alert->product?->name }}</p>
            <p class="text-xs text-slate-500">Stok saat alert: {{ $alert->stock_at_alert }} {{ $alert->product?->unit }}</p>
        </a>
    @empty
        <p class="rounded-xl bg-emerald-50 p-4 text-center text-sm text-emerald-700">Tidak ada stok menipis yang perlu ditindak.</p>
    @endforelse

    <section class="space-y-3 rounded-xl bg-white p-4 shadow-sm">
        <h2 class="text-sm font-semibold text-slate-900">Rekomendasi restock</h2>
        <p class="text-xs text-slate-500">Target dua kali batas minimum. Draft penerimaan belum mengubah stok sampai diposting.</p>

        <div class="space-y-1">
            @forelse ($recommendations as $row)
                <div wire:key="restock-{{ $row['product']->id }}" class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 p-2">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-slate-900">{{ $row['product']->name }}</p>
                        <p class="text-xs text-slate-500">
                            stok {{ $row['product']->stock }} / min {{ $row['product']->min_stock }} {{ $row['product']->unit }}
                            @if ($row['product']->location) &middot; {{ $row['product']->location->code }} @endif
                        </p>
                    </div>
                    <span class="shrink-0 rounded-full bg-emerald-100 px-3 py-1 text-sm font-semibold text-emerald-700">
                        +{{ $row['suggested_quantity'] }}
                    </span>
                </div>
            @empty
                <p class="rounded-lg bg-emerald-50 p-3 text-center text-xs text-emerald-700">Semua stok berada di atas batas minimum.</p>
            @endforelse
        </div>

        @if ($recommendations !== [])
            <div class="grid grid-cols-2 gap-2">
                <button type="button" wire:click="createDraft" class="rounded-lg bg-slate-900 py-2.5 text-sm font-semibold text-white">
                    Buat Draft Penerimaan
                </button>
                <button type="button" wire:click="exportRestock" class="rounded-lg bg-slate-100 py-2.5 text-sm font-semibold text-slate-700">
                    Unduh CSV
                </button>
            </div>
        @endif

        @error('restock') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
        @if ($status)
            <p class="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ $status }}</p>
        @endif
    </section>
</div>
