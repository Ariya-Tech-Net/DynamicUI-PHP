<?php

namespace AriyaTech\DynamicUI\Tests\Platform;

use AriyaTech\DynamicUI\Support\PlatformSettings;
use AriyaTech\DynamicUI\Support\ServerStatus;
use AriyaTech\DynamicUI\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * The dashboard's server-status card (§12.11): one ui-settings switch decides whether
 * the brand payload names the endpoint, and whether the endpoint measures anything.
 */
class ServerStatusTest extends TestCase
{
    use RefreshDatabase;

    private string $proc;

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $app['config']->set('dynamic-ui.platform_settings.enabled', true);
        $app['config']->set('dynamic-ui.platform_settings.middleware', ['api']);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->proc = sys_get_temp_dir() . '/dui-proc-' . uniqid();
        mkdir($this->proc);
        file_put_contents("$this->proc/meminfo", "MemTotal:       8000000 kB\nMemFree:         500000 kB\nMemAvailable:   6000000 kB\nSwapTotal:      2000000 kB\nSwapFree:       1500000 kB\n");
        file_put_contents("$this->proc/cpuinfo", "processor\t: 0\nmodel name\t: x\n\nprocessor\t: 1\nmodel name\t: x\n");
        file_put_contents("$this->proc/uptime", "3725.40 7000.10\n");
        file_put_contents("$this->proc/stat", "cpu  100 0 100 800 0 0 0 0 0 0\ncpu0 50 0 50 400 0 0 0 0 0 0\n");
    }

    public function test_it_is_off_by_default_and_the_payload_says_nothing(): void
    {
        $this->assertArrayNotHasKey('serverStatus', $this->getJson('/api/platform')->json('platform'));
        $this->getJson('/api/admin/ui-settings/server-status')->assertOk()->assertExactJson(['enabled' => false]);
    }

    public function test_switching_it_on_names_the_endpoint_and_measures(): void
    {
        PlatformSettings::put('dashboard.server_status', true);

        $card = $this->getJson('/api/platform')->json('platform.serverStatus');
        $this->assertSame(route('dynamic-ui.server-status'), $card['url']);
        $this->assertSame(10, $card['interval']);

        $status = $this->getJson('/api/admin/ui-settings/server-status')->assertOk()->assertJsonPath('enabled', true)->json('status');
        $this->assertArrayHasKey('cpu', $status);
        $this->assertArrayHasKey('memory', $status);
        $this->assertArrayHasKey('disk', $status);
    }

    public function test_the_switch_is_on_the_dashboard_tab(): void
    {
        $tabs = $this->getJson('/api/admin/ui-settings/form')->assertOk()->json('data.tabs');

        $this->assertContains('dashboard', array_column($tabs, 'key'));
    }

    public function test_memory_uses_available_not_free_and_reads_cores_and_uptime(): void
    {
        $status = (new ServerStatus($this->proc, sys_get_temp_dir(), 0))->snapshot();

        $this->assertSame(8000000 * 1024, $status['memory']['total']);
        $this->assertSame(2000000 * 1024, $status['memory']['used']);   // total − MemAvailable
        $this->assertSame(25.0, $status['memory']['percent']);
        $this->assertSame(500000 * 1024, $status['memory']['swap_used']);
        $this->assertSame(2, $status['cpu']['cores']);
        $this->assertSame(3725, $status['uptime']);
        $this->assertGreaterThan(0, $status['disk']['total']);
    }

    public function test_cpu_percent_comes_from_two_samples(): void
    {
        // Same counters twice: no elapsed jiffies, so no honest percentage.
        $status = (new ServerStatus($this->proc, sys_get_temp_dir(), 0))->snapshot();
        $this->assertNull($status['cpu']['percent']);
    }

    public function test_an_unreadable_proc_gives_nulls_not_zeros(): void
    {
        $status = (new ServerStatus('/nonexistent-proc', sys_get_temp_dir(), 0))->snapshot();

        $this->assertNull($status['memory']);
        $this->assertNull($status['uptime']);
    }
}
