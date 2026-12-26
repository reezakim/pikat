<?php

namespace App\Filament\Admin\Filters;

use App\Enums\BorrowingStatus;
use App\Enums\BorrowingType;
use App\Enums\RoleName;
use App\Models\CatalogItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/** Filter menu Pengajuan. */
class BorrowingFilters
{
    /** @return array<int, BaseFilter> */
    public static function semua(): array
    {
        return [
            SelectFilter::make('status')->label('Status')->multiple()->options(BorrowingStatus::class),
            SelectFilter::make('type')->label('Jenis')->options(BorrowingType::class),
            SelectFilter::make('tenggat')->label(__('peminjaman.waktu_kembali'))
                ->options(['hari_ini' => 'Hari ini', '24_jam' => '24 jam ke depan', 'lewat' => __('peminjaman.terlambat')])
                ->query(fn (Builder $query, array $data): Builder => self::tenggat($query, $data['value'] ?? null)),
            self::diajukan(),
            SelectFilter::make('siswa')->label('Peminjam')->searchable()
                ->relationship('user', 'name', fn (Builder $query) => $query->whereHas('role', fn (Builder $role) => $role
                    ->whereIn('name', [RoleName::Student, RoleName::Teacher, RoleName::Kaprog]))),
            SelectFilter::make('kelas')->label('Kelas')->searchable()
                ->options(fn (): array => User::query()->whereNotNull('class_name')->distinct()->orderBy('class_name')->pluck('class_name', 'class_name')->all())
                ->query(fn (Builder $query, array $data): Builder => $query->when(
                    filled($data['value'] ?? null),
                    fn (Builder $query) => $query->whereRelation('user', 'class_name', $data['value']),
                )),
            SelectFilter::make('barang')->label('Barang')->searchable()
                ->options(fn (): array => CatalogItem::query()->orderBy('name')->pluck('name', 'id')->all())
                ->query(fn (Builder $query, array $data): Builder => $query->when(
                    filled($data['value'] ?? null),
                    fn (Builder $query) => $query->whereRelation('items', 'catalog_item_id', (int) $data['value']),
                )),
            self::inventaris(),
            SelectFilter::make('penyetuju')->label('Disetujui oleh')->preload()
                ->relationship('approver', 'name', fn (Builder $query) => $query->whereHas('role', fn (Builder $role) => $role
                    ->whereIn('name', [RoleName::Toolman->value, RoleName::Admin->value]))),
            Filter::make('terlambat')->label('Terlambat saat dikembalikan')->toggle()->query(fn (Builder $query) => $query->returnedLate()),
            Filter::make('rusak')->label('Pernah rusak')->toggle()->query(fn (Builder $query) => $query->everDamaged()),
            Filter::make('batas')->label('Setelah batas jam')->toggle()
                ->query(fn (Builder $query) => $query->whereRelation('items', 'after_cutoff', true)),
        ];
    }

    /** Hari ini dan 24 jam hanya untuk transaksi yang belum selesai. */
    private static function tenggat(Builder $query, mixed $pilihan): Builder
    {
        $hari = CarbonImmutable::now(config('pikat.display_timezone'));

        return match ($pilihan) {
            'hari_ini' => $query->unfinished()->dueBetween($hari->startOfDay()->utc(), $hari->endOfDay()->utc()),
            '24_jam' => $query->unfinished()->dueBetween($hari->utc(), $hari->addDay()->utc()),
            'lewat' => $query->overdue(),
            default => $query,
        };
    }

    private static function diajukan(): Filter
    {
        return Filter::make('diajukan')
            ->schema([
                DatePicker::make('dari')->label('Diajukan dari'),
                DatePicker::make('sampai')->label('Diajukan sampai'),
            ])
            ->query(function (Builder $query, array $data): void {
                if ($dari = self::hari($data['dari'] ?? null)) {
                    $query->where('requested_at', '>=', $dari->startOfDay()->utc());
                }

                if ($sampai = self::hari($data['sampai'] ?? null)) {
                    $query->where('requested_at', '<', $sampai->addDay()->startOfDay()->utc());
                }
            })
            ->indicateUsing(function (array $data): array {
                $indikator = [];

                foreach (['dari' => 'Diajukan dari', 'sampai' => 'Diajukan sampai'] as $kunci => $label) {
                    if ($hari = self::hari($data[$kunci] ?? null)) {
                        $indikator[] = Indicator::make("{$label}: ".$hari->translatedFormat('j M Y'))->removeField($kunci);
                    }
                }

                return $indikator;
            });
    }

    private static function inventaris(): Filter
    {
        return Filter::make('inventaris')
            ->schema([TextInput::make('nomor')->label('Nomor inventaris')->maxLength(255)])
            ->query(function (Builder $query, array $data): void {
                $nomor = trim((string) ($data['nomor'] ?? ''));

                if ($nomor !== '') {
                    $query->whereHas('items.asset', fn (Builder $asset) => $asset
                        ->where('inventory_number', 'ilike', '%'.addcslashes($nomor, '%_\\').'%'));
                }
            })
            ->indicateUsing(fn (array $data): ?string => filled($data['nomor'] ?? null) ? "Nomor inventaris: {$data['nomor']}" : null);
    }

    /** Tanggal kalender WIB. Nilai yang tidak terbaca diabaikan. */
    private static function hari(mixed $value): ?CarbonImmutable
    {
        try {
            return is_string($value) && $value !== '' ? CarbonImmutable::parse($value, config('pikat.display_timezone')) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
