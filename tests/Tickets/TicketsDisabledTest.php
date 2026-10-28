<?php

namespace AriyaTech\DynamicUI\Tests\Tickets;

use AriyaTech\DynamicUI\Tests\TestCase;
use Illuminate\Support\Facades\Route;

/** The default: an install that never enables tickets gains no route and no resolver. */
class TicketsDisabledTest extends TestCase
{
    public function test_nothing_is_registered_when_disabled(): void
    {
        $this->assertFalse(config('dynamic-ui.tickets.enabled'));
        $this->assertFalse(collect(Route::getRoutes()->getRoutesByName())->keys()->contains(fn ($name) => str_contains($name, 'tickets')));
        $this->assertArrayNotHasKey('tickets', config('dynamic-ui.pages.resolvers'));
    }
}
