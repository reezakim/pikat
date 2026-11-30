<?php

namespace App\Filament\Support;

use App\Exceptions\WorkflowException;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/** Menjalankan layanan dari aksi Filament dan mengubah penolakan aturan menjadi pesan yang jelas. */
class Jalankan
{
    public static function aksi(Action $action, Closure $callback, string $success, ?string $body = null): void
    {
        self::coba($action, $callback);

        Notification::make()->title($success)->body($body)->success()->send();
    }

    public static function coba(Action $action, Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (WorkflowException $exception) {
            Notification::make()->title('Belum bisa diproses')->body($exception->getMessage())->danger()->persistent()->send();

            $action->halt();
        }
    }
}
