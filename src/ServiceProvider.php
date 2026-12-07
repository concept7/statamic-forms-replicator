<?php

namespace Concept7\StatamicFormsReplicator;

use Concept7\StatamicFormsReplicator\Exporters\CsvExporter;
use Statamic\Forms\Exporters\CsvExporter as CoreCsvExporter;
use Statamic\Providers\AddonServiceProvider;

class ServiceProvider extends AddonServiceProvider
{
    protected $viewNamespace = 'statamic-forms-replicator';

    public function register(): void
    {
        parent::register();

        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');
    }

    /**
     * Core's CSV exporter joins array values with implode(), which fails on
     * rows of fields. Every exporter the site lists with core's class gets
     * the replicator-aware one instead and keeps its own settings, such as a
     * delimiter; a site that configured a class of its own keeps it.
     */
    public function bootAddon(): void
    {
        collect(config('statamic.forms.exporters', []))
            ->filter(fn (mixed $exporter): bool => data_get($exporter, 'class') === CoreCsvExporter::class)
            ->each(fn (mixed $exporter, string $key) => config()->set("statamic.forms.exporters.{$key}.class", CsvExporter::class));
    }
}
