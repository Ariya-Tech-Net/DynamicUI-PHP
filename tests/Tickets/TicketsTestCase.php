<?php

namespace AriyaTech\DynamicUI\Tests\Tickets;

use AriyaTech\DynamicUI\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

require_once __DIR__ . '/Fixtures.php';

/** A customer (owner) portal and an agent portal on two guards — for the SLA / CSAT / import tests. */
abstract class TicketsTestCase extends TestCase
{
    use RefreshDatabase;

    protected function defineEnvironment($app): void
    {
        $config = $app['config'];
        $config->set('database.default', 'testing');
        $config->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $config->set('auth.providers.customers', ['driver' => 'eloquent', 'model' => TestCustomer::class]);
        $config->set('auth.providers.agents', ['driver' => 'eloquent', 'model' => TestAgent::class]);
        $config->set('auth.guards.customers', ['driver' => 'session', 'provider' => 'customers']);
        $config->set('auth.guards.agents', ['driver' => 'session', 'provider' => 'agents']);
        $config->set('dynamic-ui.tickets.enabled', true);
        $config->set('dynamic-ui.tickets.portals', [
            'customer' => ['role' => 'owner', 'guard' => 'customers', 'prefix' => 'api/customer/tickets'],
            'admin'    => ['role' => 'agent', 'guard' => 'agents', 'prefix' => 'api/admin/tickets'],
        ]);
        $config->set('dynamic-ui.tickets.sla.enabled', true);
        $config->set('dynamic-ui.tickets.csat.enabled', true);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['test_customers', 'test_agents'] as $table)
        {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->string('name');
                $t->string('email')->nullable();
                $t->string('password')->nullable();
                $t->timestamps();
            });
        }
    }

    protected function open(TestCustomer $customer, array $data = []): array
    {
        return $this->actingAs($customer, 'customers')
            ->postJson('/api/customer/tickets', $data + ['subject' => 'Help', 'body' => 'Please.'])
            ->assertCreated()
            ->json('ticket');
    }
}
