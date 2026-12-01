<?php

namespace App\Console\Concerns;

use App\Exceptions\WorkflowException;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Dipakai perintah impor: baca berkas atau stdin, laporan ke STDERR, dan nama pelaku konsol. */
trait MasukanCsv
{
    private function readCsv(): string
    {
        $path = (string) $this->argument('berkas');

        if ($path === '-') {
            $stream = $this->input instanceof StreamableInputInterface ? $this->input->getStream() : null;

            return (string) ($stream === null ? file_get_contents('php://stdin') : stream_get_contents($stream));
        }

        if (! is_file($path) || ! is_readable($path)) {
            throw new WorkflowException('Berkas tidak ditemukan atau tidak bisa dibaca.');
        }

        return (string) file_get_contents($path);
    }

    private function actor(): string
    {
        $user = function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? null) : null;

        return 'konsol'.($user === null ? '' : " ({$user})");
    }

    private function note(string $message): void
    {
        $this->output->getErrorStyle()->writeln($message, OutputInterface::OUTPUT_RAW);
    }

    private function fails(string $message): int
    {
        $this->note($message);

        return self::FAILURE;
    }
}
