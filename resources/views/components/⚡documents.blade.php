<?php

use App\Exceptions\StockException;
use App\Models\InventoryDocument;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\InventoryDocumentService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public string $type = InventoryDocument::TYPE_RECEIPT;

    public string $number = '';

    public ?int $supplierId = null;

    public string $destination = '';

    public string $notes = '';

    public array $quantities = [];

    public array $addBarcode = [];

    public array $itemQuantities = [];

    public ?string $status = null;

    public function mount(): void
    {
        $this->number = $this->suggestNumber();
    }

    public function updatedType(): void
    {
        $this->number = $this->suggestNumber();
        $this->resetValidation('number');
    }

    /** Bangun nomor dokumen berikutnya, mis. RCP-20261004-001. */
    public function suggestNumber(): string
    {
        $prefix = ($this->type === InventoryDocument::TYPE_RECEIPT ? 'RCP' : 'ISS').'-'.now()->format('Ymd').'-';

        $last = InventoryDocument::query()
            ->where('number', 'like', $prefix.'%')
            ->orderByDesc('number')
            ->value('number');

        $sequence = $last === null ? 1 : ((int) substr($last, -3)) + 1;

        return $prefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    public function saveDraft(): void
    {
        $validated = $this->validate([
            'type' => ['required', 'in:receipt,issue'],
            'number' => ['required', 'string', 'max:64', Rule::unique('inventory_documents', 'number')],
            'supplierId' => ['nullable', 'required_if:type,receipt', 'exists:suppliers,id'],
            'destination' => ['nullable', 'required_if:type,issue', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:255'],
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);

        $items = collect($validated['quantities'])->filter(fn ($quantity) => (int) $quantity > 0);

        if ($items->isEmpty()) {
            $this->addError('quantities', 'Isi minimal satu jumlah produk.');

            return;
        }

        $document = InventoryDocument::create([
            'number' => trim($validated['number']),
            'type' => $validated['type'],
            'status' => InventoryDocument::STATUS_DRAFT,
            'user_id' => Auth::id(),
            'supplier_id' => $validated['supplierId'],
            'destination' => filled($validated['destination']) ? trim($validated['destination']) : null,
            'document_date' => today(),
            'notes' => filled($validated['notes']) ? trim($validated['notes']) : null,
        ]);

        foreach ($items as $productId => $quantity) {
            $document->items()->create(['product_id' => $productId, 'quantity' => $quantity]);
        }

        $this->reset('supplierId', 'destination', 'notes', 'quantities');
        $this->number = $this->suggestNumber();
        $this->status = 'Draft dokumen disimpan.';
    }

    /** Tambah atau tambah jumlah item dari hasil scan/kode barcode. */
    public function addItemByBarcode(int $documentId): void
    {
        $barcode = trim($this->addBarcode[$documentId] ?? '');

        if ($barcode === '') {
            $this->addError('addBarcode', 'Masukkan barcode terlebih dahulu.');

            return;
        }

        $product = Product::query()->where('barcode', $barcode)->first();

        if (! $product || $product->isArchived()) {
            $this->addError('addBarcode', "Barcode {$barcode} tidak ditemukan atau produk diarsipkan.");

            return;
        }

        try {
            $this->upsertItem($documentId, $product->id);
        } catch (StockException $exception) {
            $this->addError('addBarcode', $exception->getMessage());

            return;
        }

        $this->addBarcode[$documentId] = '';
        $this->status = "{$product->name} ditambahkan ke dokumen.";
    }

    public function addItemByProduct(int $documentId, int $productId): void
    {
        $product = Product::query()->whereNull('archived_at')->findOrFail($productId);

        try {
            $this->upsertItem($documentId, $product->id);
        } catch (StockException $exception) {
            $this->addError('document', $exception->getMessage());

            return;
        }

        $this->status = "{$product->name} ditambahkan ke dokumen.";
    }

    /** Barcode dari scanner HID/Bluetooth: tambahkan ke draft terbaru. */
    #[On('barcode-scanned')]
    public function handleHidScan(string $code): void
    {
        $draft = InventoryDocument::query()
            ->where('status', InventoryDocument::STATUS_DRAFT)
            ->latest('id')
            ->first();

        if (! $draft) {
            $this->addError('addBarcode', 'Belum ada dokumen draft. Buat draft sebelum memindai.');

            return;
        }

        $this->addBarcode[$draft->id] = $code;
        $this->addItemByBarcode($draft->id);
    }

    public function updateItemQuantity(int $itemId): void
    {
        $quantity = (int) ($this->itemQuantities[$itemId] ?? 0);

        if ($quantity < 1) {
            $this->addError('itemQuantities', 'Jumlah minimal 1. Hapus item bila tidak diperlukan.');

            return;
        }

        try {
            $document = $this->draftForItem($itemId);
        } catch (StockException $exception) {
            $this->addError('document', $exception->getMessage());

            return;
        }

        $item = $document->items()->findOrFail($itemId);
        $item->forceFill(['quantity' => $quantity])->save();
        $this->status = 'Jumlah item diperbarui.';
    }

    public function removeItem(int $itemId): void
    {
        try {
            $document = $this->draftForItem($itemId);
        } catch (StockException $exception) {
            $this->addError('document', $exception->getMessage());

            return;
        }

        $document->items()->whereKey($itemId)->delete();

        unset($this->itemQuantities[$itemId]);
        $this->status = 'Item dihapus dari dokumen.';
    }

    public function deleteDraft(int $documentId): void
    {
        try {
            $document = $this->draftDocument($documentId);
        } catch (StockException $exception) {
            $this->addError('document', $exception->getMessage());

            return;
        }

        $document->items()->delete();
        $document->delete();

        $this->status = 'Draft dokumen dihapus.';
    }

    public function post(int $documentId, InventoryDocumentService $service): void
    {
        try {
            $service->post(InventoryDocument::findOrFail($documentId));
        } catch (StockException $exception) {
            $this->addError('document', $exception->getMessage());

            return;
        }

        $this->status = 'Dokumen berhasil diposting.';
    }

    public function cancel(int $documentId, InventoryDocumentService $service): void
    {
        try {
            $service->cancel(InventoryDocument::findOrFail($documentId));
        } catch (StockException $exception) {
            $this->addError('document', $exception->getMessage());

            return;
        }

        $this->status = 'Dokumen dibatalkan dengan mutasi reversal.';
    }

    protected function upsertItem(int $documentId, int $productId): void
    {
        $document = $this->draftDocument($documentId);
        $item = $document->items()->firstOrNew(['product_id' => $productId]);
        $item->quantity = ($item->quantity ?? 0) + 1;
        $item->save();

        $this->itemQuantities[$item->id] = $item->quantity;
    }

    protected function draftDocument(int $documentId): InventoryDocument
    {
        $document = InventoryDocument::with('items')->findOrFail($documentId);

        if ($document->status !== InventoryDocument::STATUS_DRAFT) {
            throw new StockException('Hanya dokumen draft yang dapat diubah.');
        }

        return $document;
    }

    protected function draftForItem(int $itemId): InventoryDocument
    {
        $item = \App\Models\InventoryDocumentItem::query()->findOrFail($itemId);

        return $this->draftDocument($item->inventory_document_id);
    }

    public function with(): array
    {
        $documents = InventoryDocument::query()->with(['supplier', 'items.product', 'user'])->latest('id')->limit(20)->get();

        foreach ($documents as $document) {
            foreach ($document->items as $item) {
                $this->itemQuantities[$item->id] ??= $item->quantity;
            }
        }

        return [
            'products' => Product::query()->whereNull('archived_at')->orderBy('name')->get(),
            'suppliers' => Supplier::query()->whereNull('archived_at')->orderBy('name')->get(),
            'documents' => $documents,
        ];
    }
};
?>

<div class="space-y-4">
    <form wire:submit="saveDraft" class="space-y-3 rounded-xl bg-white p-4 shadow-sm">
        <div class="grid grid-cols-2 gap-2">
            <button type="button" wire:click="$set('type', 'receipt')" class="rounded-lg py-2 text-sm font-semibold {{ $type === 'receipt' ? 'bg-emerald-600 text-white' : 'bg-slate-100' }}">Penerimaan</button>
            <button type="button" wire:click="$set('type', 'issue')" class="rounded-lg py-2 text-sm font-semibold {{ $type === 'issue' ? 'bg-red-600 text-white' : 'bg-slate-100' }}">Pengeluaran</button>
        </div>
        <input wire:model="number" placeholder="Nomor dokumen" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
        @error('number') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
        @if ($type === 'receipt')
            <select wire:model="supplierId" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                <option value="">Pilih supplier</option>
                @foreach ($suppliers as $supplier)<option value="{{ $supplier->id }}">{{ $supplier->name }}</option>@endforeach
            </select>
            @error('supplierId') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
        @else
            <input wire:model="destination" placeholder="Tujuan pengeluaran" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
            @error('destination') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
        @endif
        <div class="max-h-72 space-y-2 overflow-y-auto">
            @foreach ($products as $product)
                <label wire:key="document-product-{{ $product->id }}" class="flex items-center gap-2 rounded-lg bg-slate-50 p-2">
                    <span class="min-w-0 flex-1 truncate text-sm">{{ $product->name }} <span class="text-xs text-slate-400">({{ $product->stock }} {{ $product->unit }})</span></span>
                    <input type="number" min="0" wire:model="quantities.{{ $product->id }}" class="w-24 rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
                </label>
            @endforeach
        </div>
        @error('quantities') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
        @error('document') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
        <input wire:model="notes" placeholder="Catatan (opsional)" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
        <button type="submit" class="w-full rounded-lg bg-slate-900 py-3 text-sm font-semibold text-white">Simpan Draft</button>
    </form>

    @if ($status)<p class="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ $status }}</p>@endif
    @error('addBarcode') <p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ $message }}</p> @enderror
    @error('itemQuantities') <p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ $message }}</p> @enderror

    <div class="space-y-2">
        @foreach ($documents as $document)
            <div wire:key="document-{{ $document->id }}" class="space-y-2 rounded-xl bg-white p-3 shadow-sm">
                <div class="flex justify-between gap-2">
                    <span class="font-medium">{{ $document->number }}</span>
                    <span class="text-xs uppercase text-slate-500">{{ $document->status }}</span>
                </div>
                <p class="text-xs text-slate-500">{{ $document->type === 'receipt' ? 'Penerimaan' : 'Pengeluaran' }} &middot; {{ $document->items->count() }} item &middot; {{ $document->user?->name ?? 'Operator tidak diketahui' }}</p>

                @if ($document->status === 'draft')
                    <div class="space-y-1">
                        @foreach ($document->items as $item)
                            <div wire:key="document-item-{{ $item->id }}" class="flex items-center gap-2">
                                <span class="min-w-0 flex-1 truncate text-sm">{{ $item->product?->name ?? 'Produk dihapus' }}</span>
                                <input type="number" min="1" wire:model="itemQuantities.{{ $item->id }}"
                                       wire:change="updateItemQuantity({{ $item->id }})"
                                       class="w-20 rounded-lg border border-slate-300 px-2 py-1.5 text-sm tabular-nums">
                                <button type="button" wire:click="removeItem({{ $item->id }})"
                                        class="rounded-lg bg-red-50 px-2 py-1.5 text-xs font-semibold text-red-700">Hapus</button>
                            </div>
                        @endforeach
                    </div>

                    <div class="flex gap-2">
                        <input type="text" wire:model="addBarcode.{{ $document->id }}" inputmode="numeric" placeholder="Scan barcode"
                               class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <button type="button" wire:click="addItemByBarcode({{ $document->id }})"
                                class="rounded-lg bg-slate-200 px-3 text-sm font-medium">Tambah</button>
                    </div>

                    <div class="grid grid-cols-3 gap-2">
                        <button type="button" wire:click="post({{ $document->id }})" class="rounded-lg bg-emerald-600 py-2 text-sm font-semibold text-white">Posting</button>
                        <button type="button" wire:click="deleteDraft({{ $document->id }})" class="rounded-lg bg-slate-100 py-2 text-sm font-semibold text-slate-700">Hapus</button>
                    </div>
                @elseif ($document->status === 'posted')
                    <button type="button" wire:click="cancel({{ $document->id }})" class="w-full rounded-lg bg-red-50 py-2 text-sm font-semibold text-red-700">Batalkan</button>
                @endif
            </div>
        @endforeach
    </div>
</div>
