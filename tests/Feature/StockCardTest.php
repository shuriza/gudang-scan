<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StockCardTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_card_computes_opening_and_closing_balance(): void
    {
        $product = Product::create(['barcode' => '8991000000001', 'name' => 'Kopi', 'unit' => 'pcs', 'stock' => 15, 'min_stock' => 0]);

        $this->movement($product, 0, 10, '2026-09-01 08:00:00');
        $this->movement($product, 10, -4, '2026-09-10 08:00:00');
        $this->movement($product, 6, 14, '2026-10-02 08:00:00');
        $this->movement($product, 20, -5, '2026-10-03 08:00:00');

        $card = Livewire::test('reports')
            ->set('cardProductId', $product->id)
            ->set('dateFrom', '2026-10-01')
            ->set('dateTo', '2026-10-31')
            ->get('stockCard');

        $this->assertSame(6, $card['opening'], 'Stok awal = saldo sebelum rentang.');
        $this->assertSame(15, $card['closing'], 'Stok akhir = stok awal + mutasi rentang.');
        $this->assertSame(2, $card['movements']->count());
    }

    public function test_stock_card_is_null_without_selected_product(): void
    {
        $this->assertNull(
            Livewire::test('reports')->get('stockCard')
        );
    }

    private function movement(Product $product, int $before, int $delta, string $createdAt): void
    {
        $movement = $product->movements()->create([
            'type' => $delta >= 0 ? StockMovement::TYPE_IN : StockMovement::TYPE_OUT,
            'quantity' => $delta,
            'stock_before' => $before,
            'stock_after' => $before + $delta,
            'note' => 'uji',
        ]);

        $movement->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();
    }
}
