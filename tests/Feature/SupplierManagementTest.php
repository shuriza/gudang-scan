<?php

namespace Tests\Feature;

use App\Models\InventoryDocument;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SupplierManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_supplier_can_be_created_and_trimmed(): void
    {
        Livewire::test('suppliers')
            ->set('name', '  Supplier Baru  ')
            ->set('phone', ' 08123456789 ')
            ->set('notes', '  Kirim pagi ')
            ->call('saveSupplier')
            ->assertHasNoErrors()
            ->assertSee('Supplier berhasil disimpan.');

        $this->assertDatabaseHas('suppliers', [
            'name' => 'Supplier Baru',
            'phone' => '08123456789',
            'notes' => 'Kirim pagi',
        ]);
    }

    public function test_empty_optional_fields_are_stored_as_null(): void
    {
        Livewire::test('suppliers')
            ->set('name', 'Tanpa Kontak')
            ->set('phone', '')
            ->set('notes', '')
            ->call('saveSupplier')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('suppliers', ['name' => 'Tanpa Kontak', 'phone' => null, 'notes' => null]);
    }

    public function test_supplier_can_be_edited(): void
    {
        $supplier = Supplier::create(['name' => 'Lama']);

        Livewire::test('suppliers')
            ->call('editSupplier', $supplier->id)
            ->assertSet('name', 'Lama')
            ->set('name', 'Baru')
            ->call('saveSupplier')
            ->assertHasNoErrors();

        $this->assertSame('Baru', $supplier->fresh()->name);
    }

    public function test_supplier_used_by_document_cannot_be_archived(): void
    {
        $supplier = Supplier::create(['name' => 'Dipakai']);
        InventoryDocument::create([
            'number' => 'DOC-SUP',
            'type' => InventoryDocument::TYPE_RECEIPT,
            'status' => InventoryDocument::STATUS_DRAFT,
            'supplier_id' => $supplier->id,
            'document_date' => today(),
        ]);

        Livewire::test('suppliers')
            ->call('archiveSupplier', $supplier->id)
            ->assertHasErrors('archive');

        $this->assertNull($supplier->fresh()->archived_at);
    }

    public function test_unused_supplier_can_be_archived_and_restored(): void
    {
        $supplier = Supplier::create(['name' => 'Bebas']);

        Livewire::test('suppliers')->call('archiveSupplier', $supplier->id)->assertHasNoErrors();
        $this->assertNotNull($supplier->fresh()->archived_at);

        Livewire::test('suppliers')->call('restoreSupplier', $supplier->id)->assertHasNoErrors();
        $this->assertNull($supplier->fresh()->archived_at);
    }

    public function test_operator_cannot_manage_suppliers(): void
    {
        $operator = User::factory()->create();

        Livewire::actingAs($operator)
            ->test('suppliers')
            ->set('name', 'Nakal')
            ->call('saveSupplier')
            ->assertForbidden();

        $this->assertDatabaseMissing('suppliers', ['name' => 'Nakal']);
    }
}
