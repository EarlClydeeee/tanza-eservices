<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Document;
use App\Services\DocumentStore;
use Illuminate\Console\Command;

class PurgeDocuments extends Command
{
    protected $signature = 'tanza:purge-documents {--dry-run : Only show how many files would be deleted}';

    protected $description = 'Delete files of closed requests after the retention period';

    public function handle(DocumentStore $store): int
    {
        $days = (int) config('tanza.documents.retention_days');
        if ($days < 1) {
            $this->info('No retention period is set, so nothing was deleted.');

            return self::SUCCESS;
        }
        $query = Document::whereNull('purged_at')->whereHas('request', fn ($q) => $q->where('closed_at', '<', now()->subDays($days)));
        if ($this->option('dry-run')) {
            $this->info($query->count().' files would be deleted.');

            return self::SUCCESS;
        }
        $count = 0;
        $query->lazyById(100)->each(function (Document $document) use ($store, &$count) {
            $store->purge($document);
            $count++;
        });
        AuditLog::record('documents.purged', null, ['files' => $count, 'days' => $days]);
        $this->info("$count files deleted.");

        return self::SUCCESS;
    }
}
