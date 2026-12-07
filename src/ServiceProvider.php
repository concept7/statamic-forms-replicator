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
     * rows of fields. A site that still uses it gets the replicator-aware
     * exporter instead; a site that configured its own class keeps it.
     */
    public function bootAddon(): void
    {
        if (config('statamic.forms.exporters.csv.class') === CoreCsvExporter::class) {
            config()->set('statamic.forms.exporters.csv.class', CsvExporter::class);
        }
    }
}
