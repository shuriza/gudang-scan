<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MasterDataService
{
    /**
     * Ekspor produk & lokasi sebagai CSV (lokasi ditulis lebih dulu).
     */
    public function export(): StreamedResponse
    {
        $locations = Location::query()->orderBy('code')->get();
        $products = Product::query()->with('location')->orderBy('name')->get();

        return response()->streamDownload(function () use ($locations, $products): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['tipe', 'kode', 'nama', 'satuan', 'lokasi', 'stok', 'batas_minimum']);

            foreach ($locations as $location) {
                fputcsv($handle, ['lokasi', $location->code, $location->name, '', '', '', '']);
            }

            foreach ($products as $product) {
                fputcsv($handle, [
                    'produk',
                    $product->barcode,
                    $product->name,
                    $product->unit,
                    $product->location?->code,
                    $product->stock,
                    $product->min_stock,
                ]);
            }

            fclose($handle);
        }, 'master-data.csv');
    }

    /**
     * Impor CSV master data. Stok awal hanya dipakai untuk produk baru agar
     * stok yang sudah berjalan tidak tertimpa tanpa jejak mutasi.
     *
     * @return array{locations: int, products: int, skipped: int}
     */
    public function import(string $contents): array
    {
        $rows = $this->parse($contents);
        $locationIds = [];
        $locationCount = 0;
        $productCount = 0;
        $skipped = 0;

        DB::transaction(function () use ($rows, &$locationIds, &$locationCount, &$productCount, &$skipped): void {
            foreach ($rows as $index => $row) {
                $type = strtolower(trim($row[0] ?? ''));

                if ($index === 0 && $type === 'tipe') {
                    continue;
                }

                $code = trim($row[1] ?? '');
                $name = trim($row[2] ?? '');

                if ($code === '' || $name === '') {
                    $skipped++;

                    continue;
                }

                if ($type === 'lokasi') {
                    $location = Location::firstOrCreate(
                        ['code' => mb_strtoupper($code)],
                        ['name' => $name],
                    );
                    $locationIds[mb_strtoupper($code)] = $location->id;
                    $locationCount++;

                    continue;
                }

                if ($type !== 'produk') {
                    $skipped++;

                    continue;
                }

                $locationCode = mb_strtoupper(trim($row[4] ?? ''));
                $locationId = null;

                if ($locationCode !== '') {
                    $locationId = $locationIds[$locationCode]
                        ?? Location::where('code', $locationCode)->value('id');

                    if ($locationId === null) {
                        $locationId = Location::create(['code' => $locationCode, 'name' => $locationCode])->id;
                        $locationCount++;
                    }

                    $locationIds[$locationCode] = $locationId;
                }

                $product = Product::firstOrNew(['barcode' => $code]);

                if (! $product->exists) {
                    $product->stock = (int) ($row[5] ?? 0);
                }

                $product->fill([
                    'name' => $name,
                    'unit' => trim($row[3] ?? '') ?: 'pcs',
                    'location_id' => $locationId,
                    'min_stock' => (int) ($row[6] ?? 0),
                ])->save();

                $productCount++;
            }
        });

        return ['locations' => $locationCount, 'products' => $productCount, 'skipped' => $skipped];
    }

    /**
     * @return array<int, array<int, string>>
     */
    protected function parse(string $contents): array
    {
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $contents);
        rewind($handle);

        $rows = [];

        while (($row = fgetcsv($handle)) !== false) {
            $rows[] = $row;
        }

        fclose($handle);

        if ($rows === []) {
            throw new RuntimeException('File CSV kosong.');
        }

        return $rows;
    }
}
