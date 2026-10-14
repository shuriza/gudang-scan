<?php

namespace Tests\Feature;

use App\Models\InventoryDocument;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\DocumentReportService;
use App\Services\InventoryDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_receipts_are_summarized_by_supplier(): void
    {
        $supplierA = Supplier::create(['name' => 'Supplier A']);
        $supplierB = Supplier::create(['name' => 'Supplier B']);
        $product = $this->product();

        $this->posted(InventoryDocument::TYPE_RECEIPT, $product->id, 10, $supplierA->id, null, '2026-10-02');
        $this->posted(InventoryDocument::TYPE_RECEIPT, $product->id, 5, $supplierA->id, null, '2026-10-03');
        $this->posted(InventoryDocument::TYPE_RECEIPT, $product->id, 7, $supplierB->id, null, '2026-10-04');

        $rows = app(DocumentReportService::class)->bySupplier('2026-10-01', '2026-10-31')->keyBy('label');

        $this->assertSame(15, $rows['Supplier A']['quantity']);
        $this->assertSame(2, $rows['Supplier A']['documents']);
        $this->assertSame(7, $rows['Supplier B']['quantity']);
    }

    public function test_issues_are_summarized_by_destination(): void
    {
        $product = $this->product();

        $this->posted(InventoryDocument::TYPE_ISSUE, $product->id, 4, null, 'Toko Cabang A', '2026-10-02');
        $this->posted(InventoryDocument::TYPE_ISSUE, $product->id, 6, null, 'Toko Cabang A', '2026-10-03');
        $this->posted(InventoryDocument::TYPE_ISSUE, $product->id, 3, null, 'Toko Cabang B', '2026-10-04');

        $rows = app(DocumentReportService::class)->byDestination('2026-10-01', '2026-10-31')->keyBy('label');

        $this->assertSame(10, $rows['Toko Cabang A']['quantity']);
        $this->assertSame(3, $rows['Toko Cabang B']['quantity']);
    }

    public function test_only_posted_documents_in_range_are_counted(): void
    {
        $product = $this->product();
        $supplier = Supplier::create(['name' => 'Supplier A']);

        // Draft tidak dihitung.
        $draft = $this->document(InventoryDocument::TYPE_RECEIPT, $supplier->id, null, '2026-10-02');
        $draft->items()->create(['product_id' => $product->id, 'quantity' => 99]);

        // Di luar rentang.
        $this->posted(InventoryDocument::TYPE_RECEIPT, $product->id, 5, $supplier->id, null, '2026-09-01');
        // Dalam rentang.
        $this->posted(InventoryDocument::TYPE_RECEIPT, $product->id, 8, $supplier->id, null, '2026-10-05');

        $rows = app(DocumentReportService::class)->bySupplier('2026-10-01', '2026-10-31');

        $this->assertCount(1, $rows);
        $this->assertSame(8, $rows[0]['quantity']);
    }

    public function test_export_streams_both_recaps(): void
    {
        $product = $this->product();
        $supplier = Supplier::create(['name' => 'Supplier A']);
        $this->posted(InventoryDocument::TYPE_RECEIPT, $product->id, 10, $supplier->id, null, '2026-10-02');
        $this->posted(InventoryDocument::TYPE_ISSUE, $product->id, 4, null, 'Toko A', '2026-10-03');

        $response = app(DocumentReportService::class)->export('2026-10-01', '2026-10-31');

        ob_start();
        $response->sendContent();
        $output = ob_get_clean();

        $this->assertStringContainsString('penerimaan_supplier,"Supplier A",1,10', $output);
        $this->assertStringContainsString('pengeluaran_tujuan,"Toko A",1,4', $output);
    }

    private function product(): Product
    {
        return Product::create(['barcode' => '8991000000001', 'name' => 'Kopi', 'unit' => 'pcs', 'stock' => 100, 'min_stock' => 0]);
    }

    private function document(string $type, ?int $supplierId, ?string $destination, string $date): InventoryDocument
    {
        return InventoryDocument::create([
            'number' => 'DOC-'.uniqid(),
            'type' => $type,
            'status' => InventoryDocument::STATUS_DRAFT,
            'supplier_id' => $supplierId,
            'destination' => $destination,
            'document_date' => $date,
        ]);
    }

    private function posted(string $type, int $productId, int $quantity, ?int $supplierId, ?string $destination, string $date): InventoryDocument
    {
        $document = $this->document($type, $supplierId, $destination, $date);
        $document->items()->create(['product_id' => $productId, 'quantity' => $quantity]);

        app(InventoryDocumentService::class)->post($document);

        return $document->fresh();
    }
}
