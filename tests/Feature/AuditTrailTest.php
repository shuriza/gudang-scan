<?php

namespace Tests\Feature;

use App\Models\InventoryDocument;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Services\InventoryDocumentService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_service_records_operator(): void
    {
        $product = Product::create(['barcode' => '8991000000001', 'name' => 'Produk', 'unit' => 'pcs', 'stock' => 0, 'min_stock' => 0]);

        app(StockService::class)->apply($product, StockMovement::TYPE_IN, 5, 'Stok awal');

        $this->assertSame($this->operator->id, $product->movements()->first()->user_id);
    }

    public function test_document_posting_records_operator_on_movements(): void
    {
        $product = Product::create(['barcode' => '8991000000002', 'name' => 'Produk Dok', 'unit' => 'pcs', 'stock' => 0, 'min_stock' => 0]);
        $document = InventoryDocument::create([
            'number' => 'DOC-AUDIT',
            'type' => InventoryDocument::TYPE_RECEIPT,
            'status' => InventoryDocument::STATUS_DRAFT,
            'user_id' => $this->operator->id,
            'document_date' => today(),
        ]);
        $document->items()->create(['product_id' => $product->id, 'quantity' => 3]);

        app(InventoryDocumentService::class)->post($document);

        $this->assertSame($this->operator->id, $document->movements()->first()->user_id);
        $this->assertSame($this->operator->id, $document->fresh()->user_id);
    }

    public function test_opname_records_operator(): void
    {
        $opname = StockOpname::create([
            'number' => 'OP-AUDIT',
            'status' => StockOpname::STATUS_DRAFT,
            'user_id' => $this->operator->id,
        ]);

        $this->assertSame($this->operator->id, $opname->fresh()->user_id);
    }
}
