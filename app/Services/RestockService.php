<?php

namespace App\Services;

use App\Models\InventoryDocument;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RestockService
{
    /**
     * Produk aktif yang berada pada atau di bawah batas minimum.
     *
     * @return Collection<int, Product>
     */
    public function lowStockProducts(): Collection
    {
        return Product::query()
            ->with('location:id,code')
            ->whereNull('archived_at')
            ->where('min_stock', '>', 0)
            ->whereColumn('stock', '<=', 'min_stock')
            ->orderByRaw('(min_stock - stock) DESC')
            ->orderBy('name')
            ->get();
    }

    /**
     * Rekomendasi restock: naikkan stok sampai dua kali batas minimum.
     *
     * @return array<int, array{product: Product, suggested_quantity: int}>
     */
    public function recommendations(): array
    {
        return $this->lowStockProducts()
            ->map(fn (Product $product): array => [
                'product' => $product,
                'suggested_quantity' => max(1, ($product->min_stock * 2) - $product->stock),
            ])
            ->all();
    }

    public function export(): StreamedResponse
    {
        $recommendations = $this->recommendations();

        return response()->streamDownload(function () use ($recommendations): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['barcode', 'produk', 'satuan', 'lokasi', 'stok', 'batas_minimum', 'rekomendasi']);

            foreach ($recommendations as $row) {
                $product = $row['product'];

                fputcsv($handle, [
                    $product->barcode,
                    $product->name,
                    $product->unit,
                    $product->location?->code,
                    $product->stock,
                    $product->min_stock,
                    $row['suggested_quantity'],
                ]);
            }

            fclose($handle);
        }, 'rekomendasi-restock.csv');
    }

    /**
     * Buat draft penerimaan berisi seluruh rekomendasi restock.
     */
    public function createDraft(): ?InventoryDocument
    {
        $recommendations = $this->recommendations();

        if ($recommendations === []) {
            return null;
        }

        $document = InventoryDocument::create([
            'number' => InventoryDocument::nextNumber(InventoryDocument::TYPE_RECEIPT),
            'type' => InventoryDocument::TYPE_RECEIPT,
            'status' => InventoryDocument::STATUS_DRAFT,
            'user_id' => Auth::id(),
            'document_date' => today(),
            'notes' => 'Draft otomatis dari rekomendasi restock',
        ]);

        foreach ($recommendations as $row) {
            $document->items()->create([
                'product_id' => $row['product']->id,
                'quantity' => $row['suggested_quantity'],
            ]);
        }

        return $document;
    }

    /** Query dasar untuk pemakaian lain (mis. dashboard). */
    public function lowStockQuery(): Builder
    {
        return Product::query()
            ->whereNull('archived_at')
            ->where('min_stock', '>', 0)
            ->whereColumn('stock', '<=', 'min_stock');
    }
}
