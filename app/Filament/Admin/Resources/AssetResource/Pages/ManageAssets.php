<?php

namespace App\Filament\Admin\Resources\AssetResource\Pages;

use App\Filament\Admin\Actions\LabelActions;
use App\Filament\Admin\Actions\RekapActions;
use App\Filament\Admin\Resources\AssetResource;
use App\Filament\Support\Jalankan;
use App\Models\Asset;
use App\Services\AssetRegistry;
use App\Support\PohonLokasi;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class ManageAssets extends ManageRecords
{
    private const TAB_SEMUA = 'semua';

    private const SESI_TAB = 'aset.tab-lokasi';

    private const POLA_KODE = '/^[A-Z0-9][A-Z0-9._\/-]{1,63}$/';

    protected static string $resource = AssetResource::class;

    /**
     * Dipanggil saat QR dipindai di halaman Unit Aset (kamera HP atau USB scanner).
     * Menyaring tabel sekaligus langsung membuka modal Detail bila cocok tepat 1 aset aktif.
     *
     * @return array{ditemukan: bool, nada: string, pesan: string}
     */
    public function bukaDetailDariScan(string $kode): array
    {
        $nomor = strtoupper(trim($kode));

        if ($nomor === '' || preg_match(self::POLA_KODE, $nomor) !== 1) {
            return [
                'ditemukan' => false,
                'nada' => 'err',
                'pesan' => 'Kode QR tidak valid. Pastikan memindai stiker label inventaris PIKAT.',
            ];
        }

        $this->tableSearch = $nomor;
        $this->resetPage();

        $cocok = Asset::query()
            ->where('is_active', true)
            ->whereRaw('UPPER(inventory_number) = ?', [$nomor])
            ->limit(2)
            ->get();

        if ($cocok->count() !== 1) {
            return [
                'ditemukan' => false,
                'nada' => 'warn',
                'pesan' => "Kode {$nomor} tidak ditemukan di daftar aset aktif.",
            ];
        }

        $aset = $cocok->first();

        if (! Gate::allows('view', $aset)) {
            abort(403);
        }

        if ($this->activeTab !== self::TAB_SEMUA) {
            $this->activeTab = self::TAB_SEMUA;
            session()->put(self::SESI_TAB, self::TAB_SEMUA);
        }

        if ($this->mountedActions !== []) {
            $this->unmountAction();
        }

        $this->mountTableAction('detail', (string) $aset->getKey());

        return [
            'ditemukan' => true,
            'nada' => 'ok',
            'pesan' => "Terbaca: {$aset->inventory_number}",
        ];
    }

    /** @return array<string, Tab> */
    #[Unexposed]
    public function getTabs(): array
    {
        $pohon = new PohonLokasi;
        $tabs = [self::TAB_SEMUA => Tab::make('Semua')->badge((string) $pohon->jumlahSemua())];

        foreach ($pohon->aktif() as $id) {
            $tabs["lokasi-{$id}"] = Tab::make($pohon->nama($id))
                ->badge((string) $pohon->jumlah($id))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('assets.location_id', $pohon->denganTurunan($id)))
                // Aset yang dipindah lokasinya tetap bisa diproses sampai aksinya selesai. Tab bukan batas izin.
                ->excludeQueryWhenResolvingRecord();
        }

        return $tabs;
    }

    #[Unexposed]
    public function updatedActiveTab(): void
    {
        $this->activeTab = $this->tabYangAda($this->activeTab);
        session()->put(self::SESI_TAB, $this->activeTab);

        parent::updatedActiveTab();
    }

    /** Jumlah di tab dihitung ulang setelah aset ditambah atau dipindah. */
    #[Unexposed]
    public function hitungUlangTab(): void
    {
        $this->cachedTabs = $this->getTabs();
    }

    /** Urutan: tab di alamat, tab terakhir di sesi, lalu Semua. */
    protected function loadDefaultActiveTab(): void
    {
        $this->activeTab = $this->tabYangAda(filled($this->activeTab) ? $this->activeTab : session()->get(self::SESI_TAB));
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tambah aset')->createAnother(false)
                ->using(fn (CreateAction $action, array $data, AssetRegistry $registry): Asset => Jalankan::coba(
                    $action,
                    fn () => $registry->create($data, auth()->user()),
                ))
                ->after(fn () => $this->hitungUlangTab()),
            RekapActions::unduh(),
            RekapActions::aturPenandaTangan(),
            LabelActions::scanHeader(),
            LabelActions::hubungkanHpHeader(),
            LabelActions::antreanHeader(),
        ];
    }

    /** Lokasi yang diarsipkan atau dihapus tidak lagi punya tab. */
    private function tabYangAda(mixed $tab): string
    {
        return is_string($tab) && array_key_exists($tab, $this->getCachedTabs()) ? $tab : self::TAB_SEMUA;
    }
}
