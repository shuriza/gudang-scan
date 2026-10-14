<?php

namespace App\Services;

use App\Models\InventoryDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentReportService
{
    /**
     * Rekap dokumen terposting per supplier (penerimaan).
     *
     * @return Collection<int, array{label: string, documents: int, quantity: int}>
     */
    public function bySupplier(?string $from = null, ?string $to = null): Collection
    {
        return $this->posted(InventoryDocument::TYPE_RECEIPT, $from, $to)
            ->leftJoin('suppliers', 'suppliers.id', '=', 'inventory_documents.supplier_id')
            ->leftJoin('inventory_document_items', 'inventory_document_items.inventory_document_id', '=', 'inventory_documents.id')
            ->selectRaw('COALESCE(suppliers.name, "Tanpa supplier") as label')
            ->selectRaw('COUNT(DISTINCT inventory_documents.id) as documents')
            ->selectRaw('COALESCE(SUM(inventory_document_items.quantity), 0) as quantity')
            ->groupBy('label')
            ->orderByDesc('quantity')
            ->toBase()
            ->get()
            ->map(fn ($row): array => [
                'label' => (string) $row->label,
                'documents' => (int) $row->documents,
                'quantity' => (int) $row->quantity,
            ]);
    }

    /**
     * Rekap dokumen terposting per tujuan (pengeluaran).
     *
     * @return Collection<int, array{label: string, documents: int, quantity: int}>
     */
    public function byDestination(?string $from = null, ?string $to = null): Collection
    {
        return $this->posted(InventoryDocument::TYPE_ISSUE, $from, $to)
            ->leftJoin('inventory_document_items', 'inventory_document_items.inventory_document_id', '=', 'inventory_documents.id')
            ->selectRaw('COALESCE(NULLIF(inventory_documents.destination, ""), "Tanpa tujuan") as label')
            ->selectRaw('COUNT(DISTINCT inventory_documents.id) as documents')
            ->selectRaw('COALESCE(SUM(inventory_document_items.quantity), 0) as quantity')
            ->groupBy('label')
            ->orderByDesc('quantity')
            ->toBase()
            ->get()
            ->map(fn ($row): array => [
                'label' => (string) $row->label,
                'documents' => (int) $row->documents,
                'quantity' => (int) $row->quantity,
            ]);
    }

    public function export(?string $from = null, ?string $to = null): StreamedResponse
    {
        $suppliers = $this->bySupplier($from, $to);
        $destinations = $this->byDestination($from, $to);

        return response()->streamDownload(function () use ($suppliers, $destinations): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['rekap', 'label', 'jumlah_dokumen', 'total_item']);

            foreach ($suppliers as $row) {
                fputcsv($handle, ['penerimaan_supplier', $row['label'], $row['documents'], $row['quantity']]);
            }

            foreach ($destinations as $row) {
                fputcsv($handle, ['pengeluaran_tujuan', $row['label'], $row['documents'], $row['quantity']]);
            }

            fclose($handle);
        }, 'rekap-dokumen.csv');
    }

    /** @return Builder<InventoryDocument> */
    protected function posted(string $type, ?string $from, ?string $to): Builder
    {
        return InventoryDocument::query()
            ->where('inventory_documents.type', $type)
            ->where('inventory_documents.status', InventoryDocument::STATUS_POSTED)
            ->when($from !== null && $from !== '', fn (Builder $query) => $query->whereDate('inventory_documents.document_date', '>=', $from))
            ->when($to !== null && $to !== '', fn (Builder $query) => $query->whereDate('inventory_documents.document_date', '<=', $to));
    }
}
