<?php

namespace Concept7\StatamicFormsReplicator\Tests;

use Concept7\StatamicFormsReplicator\ServiceProvider;
use Illuminate\Support\Facades\File;
use Statamic\Testing\AddonTestCase;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

abstract class TestCase extends AddonTestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected string $addonServiceProvider = ServiceProvider::class;

    protected function tearDown(): void
    {
        File::deleteDirectory($this->formsDirectory());

        parent::tearDown();
    }

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('cache.default', 'array');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('statamic.routes.enabled', false);
        $app['config']->set('statamic.forms.forms', $this->formsDirectory());
    }

    private function formsDirectory(): string
    {
        return sys_get_temp_dir().'/statamic-forms-replicator-tests/forms';
    }
}
