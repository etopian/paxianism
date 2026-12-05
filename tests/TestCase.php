<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The search runs through Scout's IN-MEMORY engine in the
        // test suite: no test needs a running Typesense server, and
        // no test writes into the development index.
        //
        // The driver is set here and not only in `phpunit.xml`
        // because a CACHED config (`php artisan config:cache`) would
        // otherwise win over the environment file: the tests would
        // then talk to the real search server.
        //
        // A test that needs the real engine (the `RequiresTypesense`
        // group) sets the driver back to `typesense` itself.
        config(['scout.driver' => 'collection']);
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
