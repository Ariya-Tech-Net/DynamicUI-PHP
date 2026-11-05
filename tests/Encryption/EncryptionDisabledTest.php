<?php

namespace AriyaTech\DynamicUI\Tests\Encryption;

use AriyaTech\DynamicUI\Http\Middleware\EncryptedPayloads;
use AriyaTech\DynamicUI\Tests\TestCase;
use Illuminate\Contracts\Http\Kernel;

/** No key: not a no-op in the stack, but no middleware at all (§17). */
class EncryptionDisabledTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->post('/echo', fn (\Illuminate\Http\Request $request) => $request->all());
    }

    public function test_without_a_key_the_platform_payload_has_no_switches_and_the_screen_no_tab(): void
    {
        $this->assertArrayNotHasKey('encryption', \AriyaTech\DynamicUI\Support\PlatformBrand::current()->toArray());
        $this->assertArrayNotHasKey('encryption', \AriyaTech\DynamicUI\Support\PlatformSettingsSchema::grouped());
    }

    public function test_without_a_key_nothing_is_installed_or_encrypted(): void
    {
        $this->assertFalse($this->app->make(Kernel::class)->hasMiddleware(EncryptedPayloads::class));

        $response = $this->postJson('/echo', ['title' => 'plain'], ['X-Dui-Encrypted' => '1']);

        $response->assertExactJson(['title' => 'plain']);
    }
}
