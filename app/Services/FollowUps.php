<?php

namespace App\Services;

use App\Enums\BorrowingItemStatus;
use App\Enums\DamageCause;
use App\Enums\FollowUpStatus;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\FollowUp;
use App\Models\FollowUpMessage;
use App\Models\User;
use App\Notifications\KerusakanDiteruskan;
use App\Notifications\PesanBaru;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Kerusakan dan tindak lanjut. Tidak ada data yang dihapus.
 *
 * Urutan kunci sama dengan BorrowingWorkflow: transaksi, item, aset, kelengkapan, lalu kasus.
 */
class FollowUps
{
    /** Privat: berkasnya hanya keluar lewat FollowUpPhotoController. */
    public const PHOTO_DISK = 'local';

    public const MAX_PHOTOS = 3;

    private const PHOTO_SIDE = 1600;

    public function __construct(private AuditLogger $audit, private Pemberitahuan $kabar, private LoanComponents $components, private ImageProcessor $images) {}

    /**
     * Dipanggil inspect() saat hasilnya rusak, di dalam transaksinya. Aman diulang.
     *
     * @param  array<int, UploadedFile>  $photos
     */
    public function open(BorrowingItem $item, Asset $asset, User $actor, string $notes, array $photos = []): FollowUp
    {
        $followUp = FollowUp::query()->firstOrCreate(['borrowing_item_id' => $item->id], [
            'asset_id' => $asset->id,
            'student_id' => $item->borrower_id,
            'status' => FollowUpStatus::Open,
            'damage_notes' => $notes,
            'checkout_condition' => $item->checkoutInspection()->first()?->condition_status,
            'return_condition' => $asset->condition_status,
        ]);

        if ($followUp->wasRecentlyCreated) {
            $this->storePhotos($followUp, $photos);
            $this->audit->record('followup.opened', $followUp, $actor, null, [
                'asset' => $asset->inventory_number,
                'borrowing_item_id' => $item->id,
                ...($photos === [] ? [] : ['photos' => count($photos)]),
            ]);
        }

        return $followUp;
    }

    /** Toolman meneruskan laporan ke Kaprog. Dugaan penyebab dan keterangan peminjam hanya untuk petugas. */
    public function forward(FollowUp $followUp, User $actor, ?string $note = null, ?DamageCause $cause = null, ?string $statement = null): FollowUp
    {
        Gate::forUser($actor)->authorize('forward', $followUp);

        return DB::transaction(function () use ($followUp, $actor, $note, $cause, $statement): FollowUp {
            $followUp = $this->lock($followUp, [FollowUpStatus::Open], 'Laporan ini sudah diteruskan atau sudah selesai.');
            $followUp->update([
                'status' => FollowUpStatus::Forwarded,
                'forwarded_by' => $actor->id,
                'forwarded_at' => now(),
                'forward_note' => filled($note) ? trim($note) : null,
                'suspected_cause' => $cause,
                'student_statement' => filled($statement) ? trim($statement) : null,
            ]);
            $this->auditStatus('followup.forwarded', $followUp, $actor, FollowUpStatus::Open, $cause === null ? [] : ['suspected_cause' => $cause->value]);
            $peminjam = $followUp->student;
            $this->kabar->kePeran(RoleName::Kaprog, new KerusakanDiteruskan($followUp), $actor, $peminjam);

            // Kaprog tidak menangani kasusnya sendiri. Bila ia satu-satunya Kaprog, hanya Admin yang bisa menyelesaikannya.
            if ($peminjam->hasRole(RoleName::Kaprog)) {
                $this->kabar->kePeran(RoleName::Admin, new KerusakanDiteruskan($followUp), $actor);
            }

            return $followUp;
        });
    }

    /** Kaprog atau Admin mengirim pesan. Isinya tidak masuk audit log. */
    public function sendMessage(FollowUp $followUp, User $actor, ?string $body): FollowUpMessage
    {
        Gate::forUser($actor)->authorize('handle', $followUp);

        $body = $this->required($body, 'Isi pesan wajib diisi.');

        return DB::transaction(function () use ($followUp, $actor, $body): FollowUpMessage {
            $followUp = $this->lock($followUp, FollowUpStatus::withKaprog(), 'Kasus ini tidak sedang ditangani Kaprog.');
            $before = $followUp->status;
            $message = $followUp->messages()->create(['sender_id' => $actor->id, 'body' => $body]);
            $followUp->update(['status' => FollowUpStatus::Notified]);
            $this->auditStatus('followup.message_sent', $followUp, $actor, $before, ['message_id' => $message->id]);
            $this->kabar->ke($followUp->student_id, new PesanBaru($message->setRelation('followUp', $followUp)->setRelation('sender', $actor)), $actor);

            return $message;
        });
    }

    /** Tutup tanpa perbaikan: aset tidak dapat dipakai, kewajiban pada transaksinya selesai. */
    public function writeOff(FollowUp $followUp, User $actor, ?string $reason): FollowUp
    {
        Gate::forUser($actor)->authorize('handle', $followUp);

        $reason = $this->required($reason, 'Alasan penutupan wajib diisi.');

        return DB::transaction(function () use ($followUp, $actor, $reason): FollowUp {
            $borrowing = Borrowing::query()->lockForUpdate()->findOrFail($followUp->borrowingItem()->value('borrowing_id'));
            BorrowingItem::query()->lockForUpdate()->findOrFail($followUp->borrowing_item_id);
            $asset = Asset::query()->lockForUpdate()->findOrFail($followUp->asset_id);
            $followUp = $this->lock($followUp, FollowUpStatus::withKaprog(), 'Kasus ini tidak sedang ditangani Kaprog.');
            $before = $followUp->status;

            $followUp->update([
                'status' => FollowUpStatus::WrittenOff,
                'resolved_at' => now(),
                'resolved_by' => $actor->id,
                'closing_reason' => $reason,
            ]);
            $asset->update(['operational_status' => OperationalStatus::Unusable]);
            $this->completeItem($followUp, $borrowing);
            $this->auditStatus('followup.written_off', $followUp, $actor, $before, ['asset' => $asset->inventory_number]);

            return $followUp;
        });
    }

    /**
     * Menutup kasus aset yang kondisinya sudah kembali layak. Aman dipanggil berulang.
     *
     * Dipanggil AssetRegistry setelah lockBorrowings(), di dalam transaksinya.
     *
     * @param  array<int, mixed>  $replacements  [borrowing_component_id => sudah ada penggantinya], wajib untuk tiap kelengkapan yang dilaporkan rusak
     */
    public function resolve(Asset $asset, User $actor, array $replacements = []): int
    {
        Gate::forUser($actor)->authorize('update', $asset);

        if (! $asset->condition_status->isBorrowable()) {
            return 0;
        }

        return DB::transaction(function () use ($asset, $actor, $replacements): int {
            $this->lockBorrowings($asset->id);
            $replaced = $this->components->settleReplacements($asset, $replacements);
            $followUps = $this->unresolved($asset->id)->orderBy('id')->lockForUpdate()->get();

            foreach ($followUps as $followUp) {
                $before = $followUp->status;
                $followUp->update([
                    'status' => FollowUpStatus::Resolved,
                    'resolved_at' => now(),
                    'resolved_by' => $actor->id,
                    'resolved_condition' => $asset->condition_status,
                ]);
                $this->completeItem($followUp, Borrowing::query()->findOrFail($followUp->borrowingItem()->value('borrowing_id')));
                $this->auditStatus('followup.resolved', $followUp, $actor, $before, [
                    'asset' => $asset->inventory_number,
                    'condition' => $asset->condition_status->value,
                    ...($replaced === [] ? [] : ['replacements' => $replaced]),
                ]);
            }

            return $followUps->count();
        });
    }

    /** Dikunci sebelum asetnya, supaya urutannya sama dengan alur peminjaman. */
    public function lockBorrowings(int $assetId): void
    {
        Borrowing::query()
            ->whereHas('items', fn ($items) => $items->whereIn('borrowing_items.id', $this->unresolved($assetId)->select('borrowing_item_id')))
            ->orderBy('id')->lockForUpdate()->get();
    }

    public function markRead(FollowUpMessage $message, User $student): void
    {
        Gate::forUser($student)->authorize('read', $message);

        FollowUpMessage::query()->whereKey($message->id)->unread()->update(['read_at' => now()]);
    }

    /**
     * Foto hanya masuk saat kasusnya dibuat. Tidak ada jalan menambah, mengganti, atau menghapusnya sesudah itu.
     *
     * @param  array<int, UploadedFile>  $files
     */
    private function storePhotos(FollowUp $followUp, array $files): void
    {
        if (count($files) > self::MAX_PHOTOS) {
            throw new WorkflowException('Foto kerusakan paling banyak '.self::MAX_PHOTOS.'.');
        }

        $disk = Storage::disk(self::PHOTO_DISK);

        foreach ($files as $file) {
            $jpeg = $this->images->toJpeg($file, self::PHOTO_SIDE);
            $path = 'kerusakan/'.Str::lower(Str::random(40)).'.jpg';
            DB::afterRollBack(fn () => $disk->delete($path));

            if (! $disk->put($path, $jpeg)) {
                throw new WorkflowException('Foto gagal disimpan. Coba lagi.');
            }

            $followUp->photos()->create(['path' => $path]);
        }
    }

    private function unresolved(int $assetId): Builder
    {
        return FollowUp::query()->where('asset_id', $assetId)->whereIn('status', FollowUpStatus::unresolved());
    }

    private function completeItem(FollowUp $followUp, Borrowing $borrowing): void
    {
        BorrowingItem::query()->whereKey($followUp->borrowing_item_id)
            ->where('item_status', BorrowingItemStatus::FollowUp)
            ->update(['item_status' => BorrowingItemStatus::Completed]);

        $borrowing->refreshStatus();
    }

    /** @param  array<int, FollowUpStatus>  $expected */
    private function lock(FollowUp $followUp, array $expected, string $message): FollowUp
    {
        $locked = FollowUp::query()->lockForUpdate()->findOrFail($followUp->id);

        if (! in_array($locked->status, $expected, true)) {
            throw new WorkflowException("{$message} Status saat ini: {$locked->status->getLabel()}.");
        }

        return $locked;
    }

    private function required(?string $text, string $message): string
    {
        $text = trim((string) $text);

        return $text !== '' ? $text : throw new WorkflowException($message);
    }

    /** @param  array<string, mixed>  $extra */
    private function auditStatus(string $action, FollowUp $followUp, User $actor, FollowUpStatus $before, array $extra = []): void
    {
        $this->audit->record($action, $followUp, $actor, ['status' => $before->value], ['status' => $followUp->status->value, ...$extra]);
    }
}
