<?php

namespace App\Notifications;

use App\Filament\Admin\Resources\BorrowingResource;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\Borrowing;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification as NotifikasiFilament;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Notifikasi database untuk lonceng Filament: judul pendek, isi satu kalimat, dan tautan ke halaman terkait.
 *
 * Satu kelas per jenis peristiwa. Dikirim lewat App\Services\Pemberitahuan dari layanan domain yang mengubah
 * statusnya, di dalam transaksi yang sama: bila perubahan dibatalkan, notifikasinya ikut batal.
 */
abstract class PemberitahuanPikat extends Notification
{
    abstract public function judul(): string;

    abstract public function isi(): string;

    abstract public function tautan(): string;

    abstract protected function ikon(): string;

    /** Warna semantik Filament: success, danger, warning, info. */
    abstract protected function warna(): string;

    public const SUARA_PENTING = 'penting';

    public const SUARA_LEMBUT = 'lembut';

    /** Jenis suara di browser (resources/js/pikat-suara.js). Penting hanya untuk yang harus segera ditangani. */
    public function suara(): string
    {
        return self::SUARA_LEMBUT;
    }

    /**
     * Judul di layar HP (P48). Tampil juga saat HP terkunci, jadi tidak boleh menyebut nama orang atau sanksi.
     */
    public function judulPush(): string
    {
        return $this->judul();
    }

    /**
     * Isi di layar HP. Bawaannya sengaja umum, bukan isi(): jenis baru yang lupa diatur tidak membocorkan nama siswa.
     * Kelas yang menimpanya tidak boleh menyebut nama orang, kelas, alasan, isi pesan, atau sanksi.
     */
    public function isiPush(): string
    {
        return 'Buka PIKAT untuk melihat rinciannya.';
    }

    /**
     * Peminjam yang transaksinya diberitakan ke petugas. Petugas yang menerima adalah yang satu ruang demo dengannya (P35).
     * Null: bukan tentang transaksi peminjam.
     */
    public function siswaTerkait(): ?User
    {
        return null;
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return NotifikasiFilament::make()
            ->title($this->judul())
            ->body($this->isi())
            ->icon($this->ikon())
            ->iconColor($this->warna())
            ->actions([Action::make('buka')->label('Buka')->url($this->tautan())->markAsRead()])
            ->getDatabaseMessage() + ['suara' => $this->suara()];
    }

    protected static function siswa(User $siswa): string
    {
        return "{$siswa->name} ({$siswa->keteranganPeminjam()})";
    }

    protected static function potong(?string $teks, int $batas = 140): string
    {
        return Str::limit(trim(preg_replace('/\s+/', ' ', (string) $teks)), $batas);
    }

    /** Kartu transaksi di Pinjaman saya. Pengajuan terbaru ada di halaman pertama. */
    protected static function tautanSiswa(Borrowing $pinjaman): string
    {
        return PinjamanSaya::getUrl(panel: 'student')."#pinjaman-{$pinjaman->id}";
    }

    protected static function tautanPetugas(Borrowing $pinjaman): string
    {
        return BorrowingResource::getUrl('view', ['record' => $pinjaman], panel: 'admin');
    }
}
