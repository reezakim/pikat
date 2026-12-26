<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Menghapus baris akun yang sudah dipastikan tanpa riwayat bermakna. Dipanggil di dalam transaksi pemanggilnya. */
class AccountEraser
{
    /**
     * @param  array<int, int>  $ids
     * @return array<int, object> foto profil yang berkasnya dihapus setelah transaksi berhasil
     */
    public function erase(array $ids): array
    {
        $files = DB::table('users')->whereIntegerInRaw('id', $ids)->whereNotNull('avatar_path')->pluck('avatar_path')
            ->map(fn (string $path): object => (object) ['disk' => AccountManager::AVATAR_DISK, 'path' => $path])->all();

        // Catatannya tetap ada dan masih menunjuk akun lewat subject_id.
        DB::table('audit_logs')->whereIntegerInRaw('user_id', $ids)
            ->whereIn('action', MeaningfulHistory::OWN_ACCOUNT_AUDITS)->update(['user_id' => null]);
        DB::table(config('session.table', 'sessions'))->whereIntegerInRaw('user_id', $ids)->delete();
        DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())->whereIntegerInRaw('notifiable_id', $ids)->delete();
        // push_subscriptions ikut terhapus lewat kunci asingnya.
        DB::table('users')->whereIntegerInRaw('id', $ids)->delete();

        return $files;
    }
}
