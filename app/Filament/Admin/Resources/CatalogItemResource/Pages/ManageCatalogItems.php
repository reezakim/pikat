<?php

namespace App\Filament\Admin\Resources\CatalogItemResource\Pages;

use App\Filament\Admin\Resources\CatalogItemResource;
use App\Filament\Support\Jalankan;
use App\Models\CatalogItem;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCatalogItems extends ManageRecords
{
    protected static string $resource = CatalogItemResource::class;

    /** @var array<int, list<string>>|null */
    private ?array $kunciPerTipe = null;

    /**
     * Untuk kotak centang di kepala tiap tipe. Bawaan Filament menjalankan satu kueri per tipe, ini satu untuk semuanya.
     *
     * @return list<string>
     */
    public function getGroupedSelectableTableRecordKeys(?string $group): array
    {
        $this->kunciPerTipe ??= $this->getFilteredTableQuery()->select(['catalog_items.id', 'catalog_items.type_id'])->toBase()->get()
            ->groupBy(fn (object $jenis): int => $jenis->type_id ?? 0)
            ->map(fn ($jenis): array => $jenis->map(fn (object $satu): string => (string) $satu->id)->all())->all();

        return $this->kunciPerTipe[(int) $group] ?? [];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tambah barang')->createAnother(false)
                ->using(fn (CreateAction $action, array $data): CatalogItem => Jalankan::coba($action, fn () => CatalogItem::create(CatalogItemResource::simpanKelengkapan($data)))),
        ];
    }
}
