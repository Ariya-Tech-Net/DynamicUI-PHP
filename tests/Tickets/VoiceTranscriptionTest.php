<?php

namespace AriyaTech\DynamicUI\Tests\Tickets;

use AriyaTech\DynamicUI\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

require_once __DIR__ . '/Fixtures.php';

/**
 * Server-side dictation — the path for the languages a browser cannot dictate
 * (Kurdish). Behind the portal's guard, throttled, and the provider's error text
 * never reaches the user.
 */
class VoiceTranscriptionTest extends TestCase
{
    use RefreshDatabase;

    protected function defineEnvironment($app): void
    {
        $config = $app['config'];
        $config->set('database.default', 'testing');
        $config->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $config->set('auth.providers.customers', ['driver' => 'eloquent', 'model' => TestCustomer::class]);
        $config->set('auth.guards.customers', ['driver' => 'session', 'provider' => 'customers']);

        $config->set('dynamic-ui.tickets.enabled', true);
        $config->set('dynamic-ui.tickets.portals', [
            'customer' => ['role' => 'owner', 'guard' => 'customers', 'prefix' => 'api/customer/tickets'],
        ]);
        $config->set('dynamic-ui.voice.driver', 'openai');
        $config->set('dynamic-ui.voice.openai.key', 'sk-test');
        $config->set('dynamic-ui.voice.route', '/api/voice/transcribe');
        $config->set('dynamic-ui.voice.middleware', ['api', 'auth:customers']);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('test_customers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('password')->nullable();
            $t->timestamps();
        });
    }

    private function recording(): UploadedFile
    {
        // A real EBML header, so finfo reads it as WebM rather than octet-stream.
        return UploadedFile::fake()->createWithContent('speech.webm', "\x1A\x45\xDF\xA3" . str_repeat("\0", 64));
    }

    public function test_it_transcribes_through_the_portal_endpoint(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['text' => ' سڵاو، داواکارییەکەم نەگەیشت '])]);
        $customer = TestCustomer::create(['name' => 'Sara']);

        $this->actingAs($customer, 'customers')
            ->post('/api/customer/tickets/transcribe', ['audio' => $this->recording(), 'language' => 'ku'], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertExactJson(['text' => 'سڵاو، داواکارییەکەم نەگەیشت', 'language' => 'ku']);

        // Kurdish has no ISO hint configured, so none is sent — a hint the model
        // rejects would fail the whole request.
        Http::assertSent(function (Request $request) {
            $fields = collect($request->data())->pluck('contents', 'name');

            return str_ends_with($request->url(), '/audio/transcriptions')
                && $request->hasHeader('Authorization', 'Bearer sk-test')
                && ! $fields->has('language');
        });
    }

    public function test_a_configured_language_carries_its_hint(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['text' => 'مرحبا'])]);

        $this->actingAs(TestCustomer::create(['name' => 'Sara']), 'customers')
            ->post('/api/customer/tickets/transcribe', ['audio' => $this->recording(), 'language' => 'ar'], ['Accept' => 'application/json'])
            ->assertOk();

        Http::assertSent(fn (Request $request) => collect($request->data())->pluck('contents', 'name')->get('language') === 'ar');
    }

    public function test_the_meta_endpoint_advertises_the_url_once_a_driver_is_set(): void
    {
        $voice = $this->actingAs(TestCustomer::create(['name' => 'Sara']), 'customers')
            ->getJson('/api/customer/tickets/meta')
            ->json('meta.voice');

        $this->assertStringEndsWith('/api/customer/tickets/transcribe', $voice['transcribeUrl']);
        $this->assertSame('ckb-IQ', $voice['languages']['ku']);
    }

    public function test_a_provider_failure_is_a_502_with_a_plain_message(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'quota exceeded for org-123']], 429)]);

        $response = $this->actingAs(TestCustomer::create(['name' => 'Sara']), 'customers')
            ->post('/api/customer/tickets/transcribe', ['audio' => $this->recording(), 'language' => 'en'], ['Accept' => 'application/json'])
            ->assertStatus(502);

        $this->assertStringNotContainsString('org-123', $response->getContent());
    }

    public function test_unknown_languages_and_non_audio_are_refused(): void
    {
        $customer = TestCustomer::create(['name' => 'Sara']);

        $this->actingAs($customer, 'customers')
            ->post('/api/customer/tickets/transcribe', ['audio' => $this->recording(), 'language' => 'fr'], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('language');

        $this->actingAs($customer, 'customers')
            ->post('/api/customer/tickets/transcribe', ['audio' => UploadedFile::fake()->createWithContent('x.php', '<?php echo 1;'), 'language' => 'en'], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('audio');
    }

    public function test_it_requires_the_portal_guard(): void
    {
        $this->post('/api/customer/tickets/transcribe', ['audio' => $this->recording(), 'language' => 'en'], ['Accept' => 'application/json'])
            ->assertUnauthorized();
    }

    public function test_the_standalone_route_serves_ordinary_forms(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['text' => 'hello'])]);

        $this->assertTrue(Route::has('dynamic-ui.voice.transcribe'));

        $this->actingAs(TestCustomer::create(['name' => 'Sara']), 'customers')
            ->post('/api/voice/transcribe', ['audio' => $this->recording(), 'language' => 'en'], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJson(['text' => 'hello']);
    }
}
