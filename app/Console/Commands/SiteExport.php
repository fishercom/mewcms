<?php

namespace App\Console\Commands;

use App\Models\CmsSite;
use App\Support\SiteExporter;
use Illuminate\Console\Command;

/**
 * Write a site's content and media to a .zip, to move it to another installation or to
 * MewCMS .NET. Sites on an older MewCMS: update the code, run `php artisan migrate` and
 * `php artisan media:import` (files of the old file manager) first, then export.
 */
class SiteExport extends Command
{
    protected $signature = 'cms:export
        {file? : Path of the .zip to write (default: storage/app/exports/<site>-<date>.zip)}
        {--site= : Id of the site to export (default: the default site)}
        {--without-leads : Leave out the messages received through forms}
        {--without-users : Leave out the user accounts (they never carry passwords)}';

    protected $description = 'Export a site\'s content and media to a .zip';

    public function handle(): int
    {
        $site = $this->option('site')
            ? CmsSite::find((int) $this->option('site'))
            : CmsSite::where('default', true)->first() ?? CmsSite::orderBy('id')->first();
        if (! $site) {
            $this->error('There is no such site.');

            return self::FAILURE;
        }

        $file = (string) ($this->argument('file') ?? storage_path('app/exports/'.str($site->name)->slug().'-'.now()->format('Ymd-His').'.zip'));
        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0755, true);
        }

        $result = (new SiteExporter($site))->write($file, ! $this->option('without-leads'), ! $this->option('without-users'));

        $this->info("Exported \"{$site->name}\" to {$file}");
        $this->line("  Pages: {$result['pages']} · Posts: {$result['posts']} · Media files: {$result['media']} · Leads: {$result['leads']}");
        foreach ($result['missing'] as $path) {
            $this->warn("  Missing file, exported without it: {$path}");
        }

        return self::SUCCESS;
    }
}
