<?php

declare(strict_types=1);

namespace HeritageApps\ErrorMonitor\Tests;

use HeritageApps\ErrorMonitor\Providers\ErrorMonitorServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [ErrorMonitorServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.name', 'TestApp');
        $app['config']->set('error-monitor.recipients', ['owner@example.test']);
        $app['config']->set('error-monitor.ai_analysis_enabled', false);
        $app['config']->set('multitenancy.current_tenant_container_key', 'currentTenant');
    }
}
