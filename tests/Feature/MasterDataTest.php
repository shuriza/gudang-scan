<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Product;
use App\Services\MasterDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_creates_locations_and_products(): void
    {
        $csv = implode("\n", [
            'tipe,kode,nama,satuan,lokasi,stok,batas_minimum',
            'lokasi,A-01,Rak A,,, ,',
            'produk,8991000000001,Kopi,pcs,A-01,10,3',
            'produk,8991000000002,Teh,pcs,B-02,5,2',
        ]);

        $result = app(MasterDataService::class)->import($csv);

        $this->assertSame(2, $result['products']);
        $this->assertSame(2, $result['locations']);

        $this->assertDatabaseHas('products', ['barcode' => '8991000000001', 'stock' => 10, 'min_stock' => 3]);
        $this->assertDatabaseHas('products', ['barcode' => '8991000000002', 'stock' => 5]);
        $this->assertDatabaseHas('locations', ['code' => 'A-01', 'name' => 'Rak A']);
        $this->assertDatabaseHas('locations', ['code' => 'B-02']);
    }

    public function test_reimport_updates_master_without_overwriting_running_stock(): void
    {
        $product = Product::create(['barcode' => '8991000000001', 'name' => 'Kopi', 'unit' => 'pcs', 'stock' => 42, 'min_stock' => 1]);

        $csv = implode("\n", [
            'tipe,kode,nama,satuan,lokasi,stok,batas_minimum',
            'produk,8991000000001,Kopi Spesial,pcs,,99,7',
        ]);

        app(MasterDataService::class)->import($csv);

        $fresh = $product->fresh();

        $this->assertSame('Kopi Spesial', $fresh->name);
        $this->assertSame(7, $fresh->min_stock);
        $this->assertSame(42, $fresh->stock, 'Stok berjalan tidak boleh tertimpa saat impor.');
    }

    public function test_rows_without_code_or_name_are_skipped(): void
    {
        $csv = implode("\n", [
            'tipe,kode,nama,satuan,lokasi,stok,batas_minimum',
            'produk,,Tanpa Kode,pcs,,1,1',
            'produk,8991000000009,,pcs,,1,1',
        ]);

        $result = app(MasterDataService::class)->import($csv);

        $this->assertSame(0, $result['products']);
        $this->assertSame(2, $result['skipped']);
    }

    public function test_export_streams_products_and_locations(): void
    {
        $location = Location::create(['code' => 'A-01', 'name' => 'Rak A']);
        Product::create(['barcode' => '8991000000001', 'name' => 'Kopi', 'unit' => 'pcs', 'stock' => 4, 'min_stock' => 1, 'location_id' => $location->id]);

        $response = app(MasterDataService::class)->export();

        ob_start();
        $response->sendContent();
        $output = ob_get_clean();

        $this->assertStringContainsString('lokasi,A-01,"Rak A"', $output);
        $this->assertStringContainsString('produk,8991000000001,Kopi,pcs,A-01,4,1', $output);
    }
}
