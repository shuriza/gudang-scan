<?php

namespace Tests\Feature;

use App\Models\InventoryDocument;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DocumentDraftTest extends TestCase
{
    use RefreshDatabase;

    public function test_item_can_be_added_by_barcode_and_quantity_accumulates(): void
    {
        $product = $this->product('8991000000001', 'Kopi');

        $document = $this->draft();

        Livewire::test('documents')
            ->set('addBarcode', [$document->id => '8991000000001'])
            ->call('addItemByBarcode', $document->id)
            ->set('addBarcode', [$document->id => '8991000000001'])
            ->call('addItemByBarcode', $document->id);

        $this->assertDatabaseHas('inventory_document_items', [
            'inventory_document_id' => $document->id,
            'product_id' => $product->id,
            'quantity' => 2,
        ]);
    }

    public function test_unknown_barcode_is_rejected(): void
    {
        $document = $this->draft();

        Livewire::test('documents')
            ->set('addBarcode', [$document->id => '0000000000000'])
            ->call('addItemByBarcode', $document->id)
            ->assertHasErrors('addBarcode');

        $this->assertSame(0, $document->items()->count());
    }

    public function test_item_quantity_can_be_updated_and_item_removed(): void
    {
        $product = $this->product('8991000000002', 'Teh');
        $document = $this->draft();
        $item = $document->items()->create(['product_id' => $product->id, 'quantity' => 1]);

        Livewire::test('documents')
            ->set('itemQuantities', [$item->id => 7])
            ->call('updateItemQuantity', $item->id);

        $this->assertSame(7, $item->fresh()->quantity);

        Livewire::test('documents')->call('removeItem', $item->id);

        $this->assertSame(0, $document->items()->count());
    }

    public function test_draft_can_be_deleted_but_posted_document_cannot(): void
    {
        $document = $this->draft();

        Livewire::test('documents')->call('deleteDraft', $document->id);

        $this->assertDatabaseMissing('inventory_documents', ['id' => $document->id]);

        $posted = $this->draft();
        $posted->forceFill(['status' => InventoryDocument::STATUS_POSTED])->save();

        Livewire::test('documents')->call('deleteDraft', $posted->id);

        $this->assertDatabaseHas('inventory_documents', ['id' => $posted->id]);
    }

    public function test_hid_scanner_event_adds_item_to_latest_draft(): void
    {
        $product = $this->product('8991000000003', 'Gula');
        $draft = $this->draft();

        Livewire::test('documents')
            ->dispatch('barcode-scanned', code: $product->barcode);

        $this->assertDatabaseHas('inventory_document_items', [
            'inventory_document_id' => $draft->id,
            'product_id' => $product->id,
            'quantity' => 1,
        ]);
    }

    private function product(string $barcode, string $name): Product
    {
        return Product::create(['barcode' => $barcode, 'name' => $name, 'unit' => 'pcs', 'stock' => 5, 'min_stock' => 0]);
    }

    private function draft(): InventoryDocument
    {
        return InventoryDocument::create([
            'number' => 'DOC-'.uniqid(),
            'type' => InventoryDocument::TYPE_RECEIPT,
            'status' => InventoryDocument::STATUS_DRAFT,
            'document_date' => today(),
        ]);
    }
}
