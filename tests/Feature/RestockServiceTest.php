<?php

namespace Tests\Feature;

use App\Models\InventoryDocument;
use App\Models\Location;
use App\Models\Product;
use App\Services\RestockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RestockServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_recommendations_target_twice_the_minimum(): void
    {
        $product = $this->product('8991000000001', 'Kopi', stock: 3, minStock: 10);

        $recommendations = app(RestockService::class)->recommendations();

        $this->assertCount(1, $recommendations);
        $this->assertSame(17, $recommendations[0]['suggested_quantity']);
        $this->assertTrue($recommendations[0]['product']->is($product));
    }

    public function test_healthy_products_are_excluded(): void
    {
        $this->product('8991000000002', 'Aman', stock: 50, minStock: 10);

        $this->assertSame([], app(RestockService::class)->recommendations());
    }

    public function test_archived_and_zero_minimum_products_are_excluded(): void
    {
        $archived = $this->product('8991000000003', 'Arsip', stock: 0, minStock: 10);
        $archived->forceFill(['archived_at' => now()])->save();

        $this->product('8991000000004', 'Tanpa Batas', stock: 0, minStock: 0);

        $this->assertSame([], app(RestockService::class)->recommendations());
    }

    public function test_export_streams_recommendations(): void
    {
        $location = Location::create(['code' => 'A-01', 'name' => 'Rak A']);
        $this->product('8991000000005', 'Gula', stock: 2, minStock: 5, locationId: $location->id);

        $response = app(RestockService::class)->export();

        ob_start();
        $response->sendContent();
        $output = ob_get_clean();

        $this->assertStringContainsString('rekomendasi', $output);
        $this->assertStringContainsString('8991000000005,Gula,pcs,A-01,2,5,8', $output);
    }

    public function test_create_draft_builds_receipt_with_all_recommendations(): void
    {
        $first = $this->product('8991000000006', 'Kopi', stock: 1, minStock: 4);
        $second = $this->product('8991000000007', 'Teh', stock: 0, minStock: 3);

        $document = app(RestockService::class)->createDraft();

        $this->assertNotNull($document);
        $this->assertSame(InventoryDocument::TYPE_RECEIPT, $document->type);
        $this->assertSame(InventoryDocument::STATUS_DRAFT, $document->status);
        $this->assertSame($this->operator->id, $document->user_id);
        $this->assertSame(2, $document->items()->count());
        $this->assertDatabaseHas('inventory_document_items', ['inventory_document_id' => $document->id, 'product_id' => $first->id, 'quantity' => 7]);
        $this->assertDatabaseHas('inventory_document_items', ['inventory_document_id' => $document->id, 'product_id' => $second->id, 'quantity' => 6]);
    }

    public function test_create_draft_returns_null_when_nothing_to_restock(): void
    {
        $this->product('8991000000008', 'Aman', stock: 20, minStock: 5);

        $this->assertNull(app(RestockService::class)->createDraft());
        $this->assertSame(0, InventoryDocument::count());
    }

    public function test_alerts_page_shows_recommendations_and_creates_draft(): void
    {
        Product::create(['barcode' => '8991000000009', 'name' => 'Gula', 'unit' => 'pcs', 'stock' => 1, 'min_stock' => 4]);

        Livewire::test('alerts')
            ->assertSee('Gula')
            ->assertSee('Rekomendasi restock')
            ->call('createDraft')
            ->assertHasNoErrors()
            ->assertSee('Draft penerimaan');

        $this->assertSame(1, InventoryDocument::query()->where('status', InventoryDocument::STATUS_DRAFT)->count());
    }

    private function product(string $barcode, string $name, int $stock, int $minStock, ?int $locationId = null): Product
    {
        return Product::create([
            'barcode' => $barcode,
            'name' => $name,
            'unit' => 'pcs',
            'stock' => $stock,
            'min_stock' => $minStock,
            'location_id' => $locationId,
        ]);
    }
}
