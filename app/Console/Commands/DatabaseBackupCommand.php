<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class DatabaseBackupCommand extends Command
{
    protected $signature = 'hrm:db-backup';

    protected $description = 'Create an automated JSON/metadata snapshot backup into MinIO object storage';

    public function handle(): int
    {
        $filename = 'backups/hrm-snapshot-'.now()->format('Ymd-His').'.json';
        $payload = json_encode([
            'app' => config('app.name'),
            'timestamp' => now()->toIso8601String(),
            'database' => config('database.connections.'.config('database.default').'.database'),
        ], JSON_PRETTY_PRINT);

        Storage::disk(config('filesystems.default', 'minio'))->put($filename, (string) $payload);
        $this->info("Backup written to {$filename}");

        return self::SUCCESS;
    }
}
