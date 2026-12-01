<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\StockBalance;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Bahan habis pakai dan permintaan contoh. Hanya dimuat pikat:demo-reset, dan semuanya bertanda DATA DEMO.
 *
 * Jenisnya dikenali dari source_reference stok awalnya, jadi tetap dikembalikan walau sudah diubah lewat layar.
 */
class DemoStockSource
{
    public const MARK = 'DATA DEMO';

    /** Rujukan, nama, satuan, kemasan, stok awal, ambang, maksimal per permintaan. */
    private const ITEMS = [
        ['DEMO-STOK-1', 'Kabel UTP', 'roll', null, 8, 2, null],
        ['DEMO-STOK-2', 'Konektor RJ45', 'bungkus', '@50 pcs', 12, 3, 2],
        // Di bawah ambang: "Stok menipis".
        ['DEMO-STOK-3', 'Protection Sleeve', 'bungkus', null, 2, 5, null],
        // Stok 0: "Habis".
        ['DEMO-STOK-4', 'Konektor BNC', 'pcs', null, 0, null, null],
        ['DEMO-STOK-5', 'Solasi Bakar', 'pak', null, 6, 2, null],
        ['DEMO-STOK-6', 'Stiker Label', 'roll', null, 4, 1, null],
    ];

    public function __construct(private StockService $stock, private ConsumableWorkflow $consumables) {}

    /** Panggil setelah semua transaksi dihapus. Mengembalikan false bila akun demo tidak ada, jadi permintaan contohnya dilewati. */
    public function sync(): bool
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Data demo tidak boleh ditanam di production.');
        }

        return DB::transaction(function (): bool {
            $category = Category::query()->firstOrCreate(['name' => 'Bahan Habis Pakai'], ['description' => self::MARK]);
            $ids = [];

            foreach (self::ITEMS as [$reference, $name, $unit, $note, $quantity, $threshold, $max]) {
                $ids[$reference] = $this->restore($reference, [
                    'name' => $name,
                    'category_id' => $category->id,
                    'manufacturer_id' => null,
                    // Katalog tidak punya kolom catatan.
                    'specification' => self::MARK,
                    'tracking_mode' => TrackingMode::Quantity,
                    'unit' => $unit,
                    'is_borrowable' => true,
                    'is_consumable' => true,
                    'is_returnable' => false,
                    'is_active' => true,
                    'low_stock_threshold' => $threshold,
                    'max_per_request' => $max,
                ], $note, $quantity);
            }

            $student = $this->account('siswa', RoleName::Student);
            $toolman = $this->account('toolman', RoleName::Toolman);

            if ($student === null || $toolman === null) {
                return false;
            }

            $this->consumables->request($student, self::MARK.': praktik memasang konektor', [$ids['DEMO-STOK-2'] => 2]);

            $done = $this->consumables->request($student, self::MARK.': praktik membuat kabel jaringan', [$ids['DEMO-STOK-1'] => 2]);
            $this->consumables->approve($done, $toolman, [$done->items()->sole()->id => 1]);
            $this->consumables->handover($done, $toolman, self::MARK);

            return true;
        });
    }

    /** @param  array<string, mixed>  $attributes */
    private function restore(string $reference, array $attributes, ?string $unitNote, int $quantity): int
    {
        $id = DB::table('stock_movements')->where('type', StockMovementType::Initial->value)
            ->where('source_reference', $reference)->value('catalog_item_id');

        $item = $id === null ? new CatalogItem : CatalogItem::query()->findOrFail($id);
        $item->fill($attributes)->save();

        // Khusus data demo, pergerakannya diulang dari awal. Model menolak penghapusan, jadi lewat tabel.
        DB::table('stock_movements')->where('catalog_item_id', $item->id)->delete();

        StockBalance::query()->firstOrNew(['catalog_item_id' => $item->id])
            ->forceFill(['location_id' => null, 'quantity' => 0, 'unit' => $attributes['unit'], 'unit_note' => $unitNote])->save();

        $this->stock->post($this->stock->lock([$item->id])->firstOrFail(), StockMovementType::Initial, $quantity, null, [
            'source_reference' => $reference,
            'note' => self::MARK,
        ]);

        return $item->id;
    }

    private function account(string $username, RoleName $role): ?User
    {
        return User::query()->where('username', $username)->where('is_active', true)
            ->whereRelation('role', 'name', $role->value)->first();
    }
}
