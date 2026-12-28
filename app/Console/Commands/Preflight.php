<?php

namespace App\Console\Commands;

use App\Models\Announcement;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;

class Preflight extends Command
{
    protected $signature = 'tanza:preflight';

    protected $description = 'List what still blocks a public launch';

    public function handle(): int
    {
        $blocks = [];
        foreach (AppServiceProvider::DRIVERS as $key => [, $drivers]) {
            if (in_array($drivers[config("tanza.$key.driver")] ?? null, AppServiceProvider::TEST_ONLY, true)) {
                $blocks[] = "The $key driver is for testing only.";
            }
        }
        $checks = [
            'APP_ENV is not production.' => ! app()->isProduction(),
            'APP_DEBUG is on.' => (bool) config('app.debug'),
            'SESSION_SECURE_COOKIE is off.' => ! config('session.secure'),
            'MAIL_MAILER does not send real email.' => in_array(config('mail.default'), ['log', 'array'], true),
            'The prototype notice is on.' => (bool) config('tanza.prototype_notice'),
            'Fees and requirements are still marked as sample content.' => (bool) config('tanza.sample_content'),
            'No document retention period is set.' => ! config('tanza.documents.retention_days'),
            'Sample accounts exist.' => User::where('email', 'like', '%@example.com')->exists(),
            'Sample announcements exist.' => Announcement::where('body', 'like', 'Sample announcement.%')->exists(),
            'PHP uploads are limited to less than 10 MB.' => UploadedFile::getMaxFilesize() < 10 * 1024 * 1024,
        ];
        $blocks = array_merge($blocks, array_keys(array_filter($checks)));
        foreach ($blocks as $block) {
            $this->line(" - $block");
        }
        $blocks ? $this->error(count($blocks).' items block launch.') : $this->info('Ready to launch.');

        return $blocks ? self::FAILURE : self::SUCCESS;
    }
}
