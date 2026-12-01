<?php

namespace App\Services;

use App\Exceptions\WorkflowException;
use App\Models\CatalogItem;
use App\Models\Manufacturer;
use App\Models\User;
use App\Support\Kunci;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Menggabungkan pabrikan ganda: semua katalognya dipindah, lalu pabrikan lama dihapus. Khusus Admin. */
class ManufacturerMerge
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * Hanya membaca.
     *
     * @return array{moved: array<int, string>, conflicts: array<int, string>}
     */
    public function preview(Manufacturer $source, Manufacturer $target, User $actor): array
    {
        Gate::forUser($actor)->authorize('bulkDelete', Manufacturer::class);

        return $this->inspect($source, $target);
    }

    /** @return int jumlah jenis katalog yang dipindah */
    public function run(Manufacturer $source, Manufacturer $target, User $actor): int
    {
        Gate::forUser($actor)->authorize('bulkDelete', Manufacturer::class);

        if ($source->is($target)) {
            throw new WorkflowException('Pilih pabrikan lain sebagai tujuan.');
        }

        return DB::transaction(function () use ($source, $target, $actor): int {
            $locked = Manufacturer::query()->whereKey([$source->id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $locked->get($source->id) ?? throw new WorkflowException('Pabrikan ini sudah dihapus.');
            $target = $locked->get($target->id) ?? throw new WorkflowException('Pabrikan tujuan sudah dihapus.');
            $plan = $this->inspect($source, $target);

            if ($plan['conflicts'] !== []) {
                throw new WorkflowException('Tidak ada yang digabung. Jenis ini sudah ada di pabrikan tujuan: '.implode('; ', $plan['conflicts']).'.');
            }

            CatalogItem::query()->where('manufacturer_id', $source->id)->orderBy('id')->lockForUpdate()->get()
                ->each(fn (CatalogItem $item) => $item->update(['manufacturer_id' => $target->id]));

            $source->delete();

            // Pabrikan ganda dari data lama tidak punya kunci. Setelah gandanya hilang, kuncinya diisi.
            if ($target->name_key === null && Manufacturer::query()->where('name_key', Kunci::dari($target->name))->doesntExist()) {
                $target->forceFill(['name_key' => Kunci::dari($target->name)])->save();
            }

            $this->audit->record('manufacturer.merged', $target, $actor,
                ['id' => $source->id, 'name' => $source->name, 'catalog_item_ids' => array_keys($plan['moved'])],
                ['merged_into' => $target->id, 'name' => $target->name, 'moved' => count($plan['moved'])]);

            return count($plan['moved']);
        });
    }

    /** @return array{moved: array<int, string>, conflicts: array<int, string>} */
    private function inspect(Manufacturer $source, Manufacturer $target): array
    {
        $items = CatalogItem::query()->where('manufacturer_id', $source->id)->orderBy('id')->get();

        return [
            'moved' => $items->pluck('name', 'id')->all(),
            'conflicts' => $items->filter(fn (CatalogItem $item): bool => $this->twinExists($item, $target))->pluck('name', 'id')->all(),
        ];
    }

    private function twinExists(CatalogItem $item, Manufacturer $target): bool
    {
        $query = CatalogItem::query()->whereKeyNot($item->id);

        return $item->type_id === null
            ? $query->sameKind($item->name, $target->id, $item->specification)->exists()
            : $query->where('identity_key', CatalogItem::identityKey($item->type_id, $target->id, $item->model, $item->specification))->exists();
    }
}
