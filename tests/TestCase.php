<?php

namespace AriyaTech\DynamicUI\Tests;

use AriyaTech\DynamicUI\DynamicUIServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

/**
 * Base case for the package's tests.
 *
 * Testbench boots a real (minimal) Laravel app, which these tests need because the
 * builders reach for framework globals throughout — `config()`, `request()`, `route()`,
 * `trans()`, `collect()`. Stubbing those by hand was the alternative the README
 * suggests for a quick repro, but it drifts: every new helper a builder starts using is
 * a new stub someone has to remember, and a stub that behaves *almost* like the real
 * thing is worse than no test at all.
 */
abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [DynamicUIServiceProvider::class];
    }
}
