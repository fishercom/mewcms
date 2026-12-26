<?php

namespace App\Console\Commands;

use App\Models\CmsSite;
use App\Support\SiteImporter;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Load a site exported by "Exportar sitio" (MewCMS or MewCMS .NET) into a site of this install. Meant for a new, empty site;
 * importing again only adds what is missing.
 */
class SiteImport extends Command
{
    protected $signature = 'cms:import
        {file : Path of the .zip written by "Exportar sitio" or cms:export}
        {--site= : Id of the site to load it into (default: the default site)}
        {--force : Import even when the site already has pages or posts}';

    protected $description = 'Import a site exported by MewCMS or MewCMS .NET into a site';

    public function handle(): int
    {
        $site = $this->option('site')
            ? CmsSite::find((int) $this->option('site'))
            : CmsSite::where('default', true)->first() ?? CmsSite::orderBy('id')->first();
        if (! $site) {
            $this->error('There is no such site.');

            return self::FAILURE;
        }
        if ($site->hasContent() && ! $this->option('force')) {
            $this->error("\"{$site->name}\" already has content. Import into a new site, or pass --force to add what is missing.");

            return self::FAILURE;
        }

        try {
            $report = (new SiteImporter($site))->import((string) $this->argument('file'));
        } catch (ValidationException $e) {
            $this->error(collect($e->errors())->flatten()->implode(' '));

            return self::FAILURE;
        }

        $this->info("Imported into \"{$site->name}\"");
        foreach ($report['steps'] as $step) {
            $this->line("  {$step['name']}: {$step['created']} created, {$step['skipped']} skipped");
        }
        foreach ($report['errors'] as $error) {
            $this->warn("  {$error}");
        }

        return self::SUCCESS;
    }
}
