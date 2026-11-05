<?php

namespace AriyaTech\DynamicUI\Tests\Encryption;

use AriyaTech\DynamicUI\Http\Middleware\EncryptedPayloads;
use AriyaTech\DynamicUI\Support\Encryption\PayloadCipher;
use AriyaTech\DynamicUI\Support\Encryption\PayloadDecryptionException;
use AriyaTech\DynamicUI\Tests\TestCase;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;

/**
 * §17, through the real HTTP kernel: the point of the middleware is what a controller
 * sees behind it, and it is global, so a route-level test would not prove it is installed.
 *
 * ECDH is symmetric, so this plays the client with the same class: its private key and
 * the server's public key reach the key the server derives from the opposite pair.
 */
class EncryptedPayloadsTest extends TestCase
{
    /** @var array{private: string, public: string} */
    private static array $server;

    /** @var array{private: string, public: string} */
    private array $client;

    protected function defineEnvironment($app): void
    {
        self::$server ??= PayloadCipher::generateKeyPair();
        $app['config']->set('dynamic-ui.encryption.private_key', self::$server['private']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = PayloadCipher::generateKeyPair();
    }

    protected function defineRoutes($router): void
    {
        $router->any('/echo', fn (Request $request) => response()->json([
            'method'  => $request->method(),
            'input'   => $request->all(),
            'query'   => $request->query(),
            'content' => $request->getContent(),
            'token'   => $request->bearerToken(),
        ]));

        $router->post('/validated', function (Request $request)
        {
            $request->validate(['title' => 'required']);

            return ['ok' => true];
        });

        $router->match(['post', 'put'], '/upload', function (Request $request)
        {
            $request->validate(['items.0.photo' => 'required|file']);
            $file = $request->file('items.0.photo');

            return [
                'method' => $request->method(),
                'title'  => $request->input('title'),
                'name'   => $file->getClientOriginalName(),
                'type'   => $file->getClientMimeType(),
                'body'   => $file->get(),
                'path'   => $file->getPathname(),
            ];
        });
    }

    /** @var array<string, string> sealed route => what it says, for working out a stamp */
    private array $routes = [];

    /** False to send a request exactly as built, with no stamp added. */
    private bool $autoStamp = true;

    /** Every request an encrypting client makes carries a stamp, so add it in one place. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        if ($this->autoStamp && isset($server['HTTP_X_DUI_KEY']) && ! isset($server['HTTP_X_DUI_STAMP']))
        {
            $server['HTTP_X_DUI_STAMP'] = $this->stampFor($method, $uri, $parameters, $server, $content);
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    private function stampFor($method, $uri, $parameters, $server, $content, array $overrides = []): string
    {
        $route = $this->routes[$server['HTTP_X_DUI_ROUTE'] ?? ''] ?? null;
        [$realMethod, $path] = $route ? [...explode(' ', $route, 2), '/'] : [$method, parse_url($uri, PHP_URL_PATH)];

        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $token = $query[EncryptedPayloads::MARKER] ?? (is_array($parameters) ? ($parameters[EncryptedPayloads::MARKER] ?? '') : '');
        $body = json_decode((string) $content, true)['data'] ?? (is_array($parameters) ? ($parameters['data'] ?? '') : '');
        $hash = fn (string $value) => $value === '' ? '' : hash('sha256', $value);

        return $this->sealToken(json_encode([
            't' => time(),
            'n' => bin2hex(random_bytes(16)),
            'm' => $realMethod,
            'p' => $path,
            'q' => $hash($method === 'GET' || isset($query[EncryptedPayloads::MARKER]) ? (string) $token : ''),
            'b' => $hash((string) $body),
            'a' => $hash((string) ($server['HTTP_X_DUI_AUTH'] ?? '')),
            ...$overrides,
        ]));
    }

    private function sealToken(string $plaintext): string
    {
        $parts = $this->cipher()->encrypt($plaintext);

        return strtr($parts['iv'] . '.' . $parts['data'], '+/', '-_');
    }

    private function cipher(): PayloadCipher
    {
        return PayloadCipher::forPeer($this->client['private'], self::$server['public'], asServer: false);
    }

    /** The X-Dui-Auth value a client sends for this Authorization header. */
    private function sealedAuth(string $authorization = 'Bearer secret-token'): string
    {
        $parts = $this->cipher()->encrypt($authorization);

        return strtr($parts['iv'] . '.' . $parts['data'], '+/', '-_');
    }

    /** What every request from an encrypting client carries. */
    private function headers(): array
    {
        return ['HTTP_X_DUI_ENCRYPTED' => '1', 'HTTP_X_DUI_KEY' => $this->client['public']];
    }

    private function envelope(string $plaintext): array
    {
        return [EncryptedPayloads::MARKER => 1, ...$this->cipher()->encrypt($plaintext)];
    }

    private function postEnvelope(string $uri, array $envelope, array $headers = [])
    {
        return $this->call('POST', $uri, [], [], [], ['CONTENT_TYPE' => 'application/json', ...$this->headers(), ...$headers], json_encode($envelope));
    }

    /** The decrypted body of an encrypted response. */
    private function open($response): array
    {
        $envelope = $response->json();
        $this->assertSame(1, $envelope[EncryptedPayloads::MARKER]);

        return json_decode($this->cipher()->decrypt($envelope['iv'], $envelope['data']), true);
    }

    private function sealFile(string $content): UploadedFile
    {
        $parts = $this->cipher()->encrypt($content);

        return UploadedFile::fake()->createWithContent('file', base64_decode($parts['iv']) . base64_decode($parts['data']));
    }

    private function postMultipart(string $uri, array $payload, array $files)
    {
        return $this->call(
            'POST',
            $uri,
            $this->envelope(json_encode($payload)),
            [],
            $files,
            ['CONTENT_TYPE' => 'multipart/form-data; boundary=x', ...$this->headers()],
        );
    }

    public function test_the_middleware_is_global_when_a_private_key_is_set(): void
    {
        $this->assertTrue($this->app->make(Kernel::class)->hasMiddleware(EncryptedPayloads::class));
    }

    public function test_the_middleware_sits_directly_after_handle_cors(): void
    {
        $global = $this->app->make(Kernel::class)->getGlobalMiddleware();

        $this->assertSame(
            array_search(HandleCors::class, $global, true) + 1,
            array_search(EncryptedPayloads::class, $global, true),
        );
    }

    /** A browser's preflight: the sealed query, and none of the custom headers. */
    public function test_a_preflight_for_an_encrypted_query_is_answered(): void
    {
        config(['cors.paths' => ['*']]);

        $response = $this->call('OPTIONS', '/echo', [EncryptedPayloads::MARKER => 'abc.def'], [], [], [
            'HTTP_ORIGIN' => 'https://panel.example',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'x-dui-key,x-dui-auth,x-dui-encrypted',
        ]);

        $this->assertLessThan(300, $response->getStatusCode());
        $this->assertTrue($response->headers->has('Access-Control-Allow-Origin'));
    }

    /** With a path outside `cors.paths`, HandleCors steps aside and this has to cope alone. */
    public function test_a_preflight_outside_the_cors_paths_is_not_refused(): void
    {
        config(['cors.paths' => ['nothing/*']]);

        $response = $this->call('OPTIONS', '/echo', [EncryptedPayloads::MARKER => 'abc.def']);

        $this->assertNotSame(400, $response->getStatusCode());
    }

    /** Without CORS headers a browser reports a network failure instead of this 400. */
    public function test_a_refused_request_still_carries_cors_headers(): void
    {
        config(['cors.paths' => ['*']]);

        $response = $this->call('GET', '/echo', [], [], [], [
            'HTTP_ORIGIN' => 'https://panel.example',
            'HTTP_X_DUI_ENCRYPTED' => '1',
        ]);

        $response->assertStatus(400);
        $this->assertTrue($response->headers->has('Access-Control-Allow-Origin'));
    }

    public function test_an_encrypted_json_request_reaches_the_controller_as_plaintext(): void
    {
        $plain = json_encode(['title' => 'مرحبا', 'nested' => ['a' => 1]]);

        $body = $this->open($this->postEnvelope('/echo', $this->envelope($plain)));

        $this->assertSame(['title' => 'مرحبا', 'nested' => ['a' => 1]], $body['input']);
        $this->assertSame($plain, $body['content']);
    }

    public function test_the_server_public_key_alone_cannot_read_a_response(): void
    {
        $response = $this->postEnvelope('/echo', $this->envelope('{"secret":"x"}'));
        $envelope = $response->json();

        // Someone who read the frontend's JavaScript has the server's public key and can
        // make a pair of their own, but not this client's private key.
        $outsider = PayloadCipher::generateKeyPair();

        $this->expectException(PayloadDecryptionException::class);
        PayloadCipher::forPeer($outsider['private'], self::$server['public'], asServer: false)->decrypt($envelope['iv'], $envelope['data']);
    }

    public function test_each_direction_has_its_own_key(): void
    {
        $response = $this->postEnvelope('/echo', $this->envelope('{"a":1}'));
        $envelope = $response->json();

        // A real response, sent straight back as a request: same parties, wrong direction.
        $this->postEnvelope('/echo', $envelope)->assertStatus(400);

        // And a request does not open with the response key.
        $request = $this->cipher()->encrypt('x');
        $this->expectException(PayloadDecryptionException::class);
        $this->cipher()->decrypt($request['iv'], $request['data']);
    }

    public function test_a_sealed_token_reaches_auth_on_every_request_shape(): void
    {
        $sealed = ['HTTP_X_DUI_AUTH' => $this->sealedAuth()];

        // JSON matters most: its decryption re-initialises the request and rebuilds headers.
        $body = $this->open($this->postEnvelope('/echo', $this->envelope('{"a":1}'), $sealed));
        $this->assertSame('secret-token', $body['token']);
        $this->assertSame(['a' => 1], $body['input']);

        $body = $this->open($this->call('GET', '/echo', [], [], [], [...$this->headers(), ...$sealed]));
        $this->assertSame('secret-token', $body['token']);

        $body = $this->open($this->call('POST', '/echo', ['title' => 'plain'], [], [], [
            'CONTENT_TYPE' => 'multipart/form-data; boundary=x', ...$this->headers(), ...$sealed,
        ]));
        $this->assertSame('secret-token', $body['token']);
    }

    public function test_a_captured_token_cannot_be_replayed_for_a_plaintext_response(): void
    {
        // No X-Dui-Encrypted: an attacker hoping to read the answer directly.
        $response = $this->call('GET', '/echo', [], [], [], [
            'HTTP_X_DUI_KEY'  => $this->client['public'],
            'HTTP_X_DUI_AUTH' => $this->sealedAuth(),
        ]);

        $this->assertSame('secret-token', $this->open($response)['token']);
        $this->assertStringNotContainsString('secret-token', $response->getContent());
    }

    public function test_a_tampered_or_keyless_sealed_token_is_refused(): void
    {
        $sealed = $this->sealedAuth();
        $tampered = $this->tamper($sealed);

        $this->call('GET', '/echo', [], [], [], [...$this->headers(), 'HTTP_X_DUI_AUTH' => $tampered])->assertStatus(400);
        $this->call('GET', '/echo', [], [], [], ['HTTP_X_DUI_AUTH' => $sealed])->assertStatus(400);
    }

    public function test_a_plain_authorization_header_still_works(): void
    {
        $response = $this->call('GET', '/echo', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer plain-client']);

        $this->assertSame('plain-client', $response->json('token'));
    }

    public function test_an_encrypted_query_string_replaces_the_token(): void
    {
        $parts = $this->cipher()->encrypt('search=abc&filters[0]=x&per_page=15');
        $token = strtr($parts['iv'] . '.' . $parts['data'], '+/', '-_');

        $body = $this->open($this->call('GET', '/echo', [EncryptedPayloads::MARKER => $token], [], [], $this->headers()));

        $this->assertSame(['search' => 'abc', 'filters' => ['x'], 'per_page' => '15'], $body['query']);
        $this->assertSame($body['query'], $body['input']);
    }

    public function test_a_request_with_nothing_to_decrypt_still_gets_an_encrypted_response(): void
    {
        $body = $this->open($this->call('GET', '/echo', [], [], [], $this->headers()));

        $this->assertSame('GET', $body['method']);
    }

    public function test_a_plain_client_is_untouched_even_with_a_key_set(): void
    {
        $response = $this->postJson('/echo', ['title' => 'plain']);

        $this->assertSame('plain', $response->json('input.title'));
        $this->assertNull($response->json(EncryptedPayloads::MARKER));
    }

    public function test_a_validation_error_is_encrypted_and_keeps_its_status(): void
    {
        $response = $this->postEnvelope('/validated', $this->envelope('{}'), ['HTTP_ACCEPT' => 'application/json']);

        $response->assertStatus(422);
        $this->assertArrayHasKey('title', $this->open($response)['errors']);
    }

    public function test_a_tampered_request_is_refused(): void
    {
        $envelope = $this->envelope('{"amount":1}');
        $raw = base64_decode($envelope['data']);
        $raw[0] = chr(ord($raw[0]) ^ 1);
        $envelope['data'] = base64_encode($raw);

        $response = $this->postEnvelope('/echo', $envelope);

        $response->assertStatus(400);
        $this->assertNull($response->json(EncryptedPayloads::MARKER));
    }

    public function test_a_missing_or_unusable_client_key_is_refused_before_the_controller_runs(): void
    {
        $ran = false;
        Route::post('/effect', function () use (&$ran)
        {
            $ran = true;

            return ['ok' => true];
        });

        $this->call('POST', '/effect', [], [], [], ['HTTP_X_DUI_ENCRYPTED' => '1'])->assertStatus(400);
        $this->call('POST', '/effect', [], [], [], ['HTTP_X_DUI_ENCRYPTED' => '1', 'HTTP_X_DUI_KEY' => 'bm90IGEga2V5'])->assertStatus(400);

        $this->assertFalse($ran);
    }

    public function test_a_client_key_on_another_curve_is_refused(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
        $public = preg_replace('/-----[^-]+-----|\s/', '', openssl_pkey_get_details($key)['key']);

        $this->call('GET', '/echo', [], [], [], ['HTTP_X_DUI_ENCRYPTED' => '1', 'HTTP_X_DUI_KEY' => $public])->assertStatus(400);
    }

    public function test_an_encrypted_multipart_request_rebuilds_fields_and_files(): void
    {
        $response = $this->postMultipart('/upload', [
            'fields' => [['title', 'hello'], ['_method', 'PUT']],
            'files'  => [['field' => 'items[0][photo]', 'name' => 'cat.png', 'type' => 'image/png', 'part' => '_dui_file_0']],
        ], ['_dui_file_0' => $this->sealFile('binary-content')]);

        $body = $this->open($response);

        $this->assertSame('PUT', $body['method']);
        $this->assertSame('hello', $body['title']);
        $this->assertSame('cat.png', $body['name']);
        $this->assertSame('image/png', $body['type']);
        $this->assertSame('binary-content', $body['body']);
        // Nothing decrypted stays on disk after the request.
        $this->assertFileDoesNotExist($body['path']);
    }

    /** Over upload_max_filesize: the same readable 422 as without encryption, not a 400. */
    /** The X-Dui-Route value a client sends for this request. */
    private function sealedRoute(string $route): string
    {
        $sealed = $this->sealedAuth($route);
        $this->routes[$sealed] = $route;

        return $sealed;
    }

    /**
     * Change one character in the middle of a token. Not the last: its low bits can be
     * base64 padding, so changing it can decode to the very same bytes.
     */
    private function tamper(string $sealed): string
    {
        $middle = (int) (strlen($sealed) * 3 / 4);
        $sealed[$middle] = $sealed[$middle] === 'A' ? 'B' : 'A';

        return $sealed;
    }

    /** A stamped request sent twice exactly as captured: only the first may work. */
    public function test_a_captured_request_cannot_be_replayed(): void
    {
        $server = [...$this->headers(), 'HTTP_X_DUI_AUTH' => $this->sealedAuth()];
        $server['HTTP_X_DUI_STAMP'] = $this->stampFor('GET', '/echo', [], $server, null);

        $this->call('GET', '/echo', [], [], [], $server)->assertStatus(200);
        $this->call('GET', '/echo', [], [], [], $server)->assertStatus(400);
    }

    public function test_a_replayed_write_never_reaches_the_controller_twice(): void
    {
        $count = 0;
        Route::post('/effect', function () use (&$count)
        {
            $count++;

            return ['ok' => true];
        });

        $body = json_encode($this->envelope('{"amount":1}'));
        $server = [...$this->headers(), 'CONTENT_TYPE' => 'application/json'];
        $server['HTTP_X_DUI_STAMP'] = $this->stampFor('POST', '/effect', [], $server, $body);

        $this->call('POST', '/effect', [], [], [], $server, $body)->assertStatus(200);
        $this->call('POST', '/effect', [], [], [], $server, $body)->assertStatus(400);
        $this->assertSame(1, $count);
    }

    public function test_a_replayed_tunnelled_request_is_refused(): void
    {
        $server = [...$this->headers(), 'CONTENT_TYPE' => 'application/json', 'HTTP_X_DUI_ROUTE' => $this->sealedRoute('DELETE /echo')];
        $server['HTTP_X_DUI_STAMP'] = $this->stampFor('POST', '/api/_dui', [], $server, null);

        $this->call('POST', '/api/_dui', [], [], [], $server)->assertStatus(200);
        $this->call('POST', '/api/_dui', [], [], [], $server)->assertStatus(400);
    }

    public function test_a_stamp_cannot_be_moved_to_another_request(): void
    {
        $auth = $this->sealedAuth();
        $server = [...$this->headers(), 'HTTP_X_DUI_AUTH' => $auth];

        // Another path.
        $server['HTTP_X_DUI_STAMP'] = $this->stampFor('GET', '/other', [], $server, null);
        $this->call('GET', '/echo', [], [], [], $server)->assertStatus(400);

        // Another method.
        $server['HTTP_X_DUI_STAMP'] = $this->stampFor('GET', '/echo', [], $server, null);
        $this->call('POST', '/echo', [], [], [], $server)->assertStatus(400);

        // Another token: the captured stamp with a different user's sealed token.
        $server['HTTP_X_DUI_STAMP'] = $this->stampFor('GET', '/echo', [], $server, null);
        $this->call('GET', '/echo', [], [], [], [...$server, 'HTTP_X_DUI_AUTH' => $this->sealedAuth('Bearer someone-else')])->assertStatus(400);

        // Another sealed body under a genuine stamp.
        $first = json_encode($this->envelope('{"amount":1}'));
        $json = [...$this->headers(), 'CONTENT_TYPE' => 'application/json'];
        $json['HTTP_X_DUI_STAMP'] = $this->stampFor('POST', '/echo', [], $json, $first);
        $this->call('POST', '/echo', [], [], [], $json, json_encode($this->envelope('{"amount":9999}')))->assertStatus(400);

        // Another sealed query.
        $query = $this->sealToken('search=one');
        $get = $this->headers();
        $get['HTTP_X_DUI_STAMP'] = $this->stampFor('GET', '/echo', [EncryptedPayloads::MARKER => $query], $get, null);
        $this->call('GET', '/echo', [EncryptedPayloads::MARKER => $this->sealToken('search=two')], [], [], $get)->assertStatus(400);
    }

    public function test_a_stamp_outside_the_window_is_refused(): void
    {
        // A minute past the limit, so the clock ticking during the test can't bring it back.
        foreach ([time() - 86460, time() + 86460] as $time)
        {
            $server = $this->headers();
            $server['HTTP_X_DUI_STAMP'] = $this->stampFor('GET', '/echo', [], $server, null, ['t' => $time]);
            $this->call('GET', '/echo', [], [], [], $server)->assertStatus(400);
        }

        // A clock some hours out still works: it is the id that stops a replay.
        $server = $this->headers();
        $server['HTTP_X_DUI_STAMP'] = $this->stampFor('GET', '/echo', [], $server, null, ['t' => time() - 7200]);
        $this->call('GET', '/echo', [], [], [], $server)->assertStatus(200);
    }

    public function test_a_missing_malformed_or_forged_stamp_is_refused(): void
    {
        $this->autoStamp = false;
        $this->call('GET', '/echo', [], [], [], $this->headers())->assertStatus(400);
        $this->call('GET', '/echo', [], [], [], [...$this->headers(), 'HTTP_X_DUI_STAMP' => 'abc.def'])->assertStatus(400);
        $this->call('GET', '/echo', [], [], [], [...$this->headers(), 'HTTP_X_DUI_STAMP' => $this->sealToken('{"t":1}')])->assertStatus(400);

        // An attacker's own key pair can make a stamp, but not for the victim's key.
        $victim = $this->headers();
        $this->client = PayloadCipher::generateKeyPair();
        $forged = $this->stampFor('GET', '/echo', [], $victim, null);
        $this->call('GET', '/echo', [], [], [], [...$victim, 'HTTP_X_DUI_STAMP' => $forged])->assertStatus(400);
    }

    public function test_a_signed_out_get_may_repeat_and_stores_nothing(): void
    {
        $server = $this->headers();
        $server['HTTP_X_DUI_STAMP'] = $this->stampFor('GET', '/echo', [], $server, null);

        $this->call('GET', '/echo', [], [], [], $server)->assertStatus(200);
        $this->call('GET', '/echo', [], [], [], $server)->assertStatus(200);
    }

    public function test_a_plain_client_needs_no_stamp(): void
    {
        $this->postJson('/echo', ['a' => 1])->assertStatus(200);
        $this->postJson('/echo', ['a' => 1])->assertStatus(200);
    }

    public function test_the_platform_payload_carries_the_switches_while_a_key_is_set(): void
    {
        $this->assertSame(
            ['text' => true, 'multipart' => false, 'hidePaths' => false],
            \AriyaTech\DynamicUI\Support\PlatformBrand::current()->toArray()['encryption'],
        );

        $keys = array_column(\AriyaTech\DynamicUI\Support\PlatformSettingsSchema::definitions(), 'key');
        $this->assertContains('encryption.hide_paths', $keys);
    }

    public function test_a_tunnelled_get_reaches_its_real_route(): void
    {
        $parts = $this->cipher()->encrypt('search=abc');
        $token = strtr($parts['iv'] . '.' . $parts['data'], '+/', '-_');

        $body = $this->open($this->call('POST', '/api/_dui?' . EncryptedPayloads::MARKER . '=' . $token, [], [], [], [
            ...$this->headers(),
            'CONTENT_TYPE'     => 'application/json',
            'HTTP_X_DUI_ROUTE' => $this->sealedRoute('GET /echo'),
            'HTTP_X_DUI_AUTH'  => $this->sealedAuth(),
        ]));

        $this->assertSame('GET', $body['method']);
        $this->assertSame(['search' => 'abc'], $body['query']);
        $this->assertSame(['search' => 'abc'], $body['input']);
        $this->assertSame('secret-token', $body['token']);
    }

    public function test_a_tunnelled_json_post_keeps_its_body(): void
    {
        $body = $this->open($this->postEnvelope('/api/_dui', $this->envelope('{"title":"hello"}'), [
            'HTTP_X_DUI_ROUTE' => $this->sealedRoute('PUT /echo'),
        ]));

        $this->assertSame('PUT', $body['method']);
        $this->assertSame(['title' => 'hello'], $body['input']);
    }

    public function test_a_tunnelled_upload_keeps_its_files_and_method_spoof(): void
    {
        $response = $this->call('POST', '/api/_dui', $this->envelope(json_encode([
            'fields' => [['title', 'hello'], ['_method', 'PUT']],
            'files'  => [['field' => 'items[0][photo]', 'name' => 'cat.png', 'type' => 'image/png', 'part' => '_dui_file_0']],
        ])), [], ['_dui_file_0' => $this->sealFile('binary-content')], [
            'CONTENT_TYPE'     => 'multipart/form-data; boundary=x',
            'HTTP_X_DUI_ROUTE' => $this->sealedRoute('POST /upload'),
            ...$this->headers(),
        ]);

        $body = $this->open($response);
        $this->assertSame('PUT', $body['method']);
        $this->assertSame('cat.png', $body['name']);
        $this->assertSame('binary-content', $body['body']);
    }

    public function test_a_tunnelled_request_still_gets_the_real_routes_errors(): void
    {
        $missing = $this->postEnvelope('/api/_dui', $this->envelope('{}'), [
            'HTTP_ACCEPT'      => 'application/json',
            'HTTP_X_DUI_ROUTE' => $this->sealedRoute('POST /no-such-route'),
        ]);
        $missing->assertStatus(404);

        $wrongMethod = $this->postEnvelope('/api/_dui', $this->envelope('{}'), [
            'HTTP_ACCEPT'      => 'application/json',
            'HTTP_X_DUI_ROUTE' => $this->sealedRoute('DELETE /validated'),
        ]);
        $wrongMethod->assertStatus(405);
    }

    public function test_a_malformed_or_misplaced_route_is_refused(): void
    {
        foreach (['TRACE /echo', 'GET echo', "GET /echo\r\nX: y", 'GET /echo?x=1', 'nonsense'] as $bad)
        {
            $this->postEnvelope('/api/_dui', $this->envelope('{}'), ['HTTP_X_DUI_ROUTE' => $this->sealedRoute($bad)])
                ->assertStatus(400);
        }

        // Only the tunnel URL may be rerouted.
        $this->postEnvelope('/echo', $this->envelope('{}'), ['HTTP_X_DUI_ROUTE' => $this->sealedRoute('GET /echo')])
            ->assertStatus(400);

        // A tampered route.
        $sealed = $this->sealedRoute('GET /echo');
        $this->postEnvelope('/api/_dui', $this->envelope('{}'), ['HTTP_X_DUI_ROUTE' => $this->tamper($sealed)])
            ->assertStatus(400);
    }

    public function test_a_route_with_no_client_key_is_refused_and_never_answered_plainly(): void
    {
        $this->call('POST', '/api/_dui', [], [], [], ['HTTP_X_DUI_ROUTE' => $this->sealedRoute('GET /echo')])
            ->assertStatus(400);
    }

    public function test_the_tunnel_url_without_a_route_is_an_ordinary_404(): void
    {
        $this->postJson('/api/_dui', [])->assertStatus(404);
    }

    public function test_a_failed_upload_reaches_the_validator(): void
    {
        $failed = new UploadedFile(__FILE__, 'file', 'application/octet-stream', UPLOAD_ERR_INI_SIZE, true);

        $response = $this->call('POST', '/upload', $this->envelope(json_encode([
            'fields' => [],
            'files'  => [['field' => 'items[0][photo]', 'name' => 'big.png', 'type' => 'image/png', 'part' => '_dui_file_0']],
        ])), [], ['_dui_file_0' => $failed], [
            'CONTENT_TYPE' => 'multipart/form-data; boundary=x',
            'HTTP_ACCEPT'  => 'application/json',
            ...$this->headers(),
        ]);

        $response->assertStatus(422);
        $this->assertArrayHasKey('items.0.photo', $this->open($response)['errors']);
    }

    public function test_bad_file_metadata_is_refused_rather_than_a_server_error(): void
    {
        $this->postMultipart('/upload', [
            'fields' => [],
            'files'  => [['field' => 'photo', 'name' => ['x'], 'part' => '_dui_file_0']],
        ], ['_dui_file_0' => $this->sealFile('x')])->assertStatus(400);

        $this->postMultipart('/upload', [
            'fields' => [],
            'files'  => [['field' => 'photo', 'part' => 'other']],
        ], ['other' => $this->sealFile('x')])->assertStatus(400);
    }

    /** The plaintext of a sealed download, split back into its type and bytes. */
    private function openDownload($response): array
    {
        $raw = $response->baseResponse->getContent();
        $parts = $this->cipher()->decrypt(base64_encode(substr($raw, 0, 12)), base64_encode(substr($raw, 12)));

        return explode("\n", $parts, 2);
    }

    public function test_a_file_download_is_sealed_with_nothing_readable_on_the_wire(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'duitest');
        file_put_contents($path, "private\nexport bytes");
        Route::get('/export', fn () => response()->download($path, 'secret-report.xlsx', ['Content-Type' => 'application/vnd.ms-excel'])->deleteFileAfterSend());

        $response = $this->call('GET', '/export', [], [], [], $this->headers());

        $this->assertSame(EncryptedPayloads::SEALED_TYPE, $response->headers->get('Content-Type'));
        $this->assertFalse($response->headers->has('Content-Disposition'));
        $this->assertStringNotContainsString('export bytes', $response->baseResponse->getContent());

        [$type, $bytes] = $this->openDownload($response);
        $this->assertStringContainsString('application/vnd.ms-excel', $type);
        $this->assertSame("private\nexport bytes", $bytes);

        // The temporary plaintext file still goes away, as it would have when sent.
        $this->assertFileDoesNotExist($path);
    }

    public function test_a_streamed_download_is_sealed(): void
    {
        Route::get('/stream', fn () => response()->streamDownload(function ()
        {
            echo 'streamed bytes';
        }, 'r.csv', ['Content-Type' => 'text/csv']));

        [$type, $bytes] = $this->openDownload($this->call('GET', '/stream', [], [], [], $this->headers()));

        $this->assertStringContainsString('text/csv', $type);
        $this->assertSame('streamed bytes', $bytes);
    }

    public function test_a_captured_token_cannot_read_a_download_either(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'duitest');
        file_put_contents($path, 'export bytes');
        Route::get('/export', fn () => response()->download($path, 'a.xlsx'));

        // No X-Dui-Encrypted: someone replaying the two captured headers.
        $response = $this->call('GET', '/export', [], [], [], [
            'HTTP_X_DUI_KEY'  => $this->client['public'],
            'HTTP_X_DUI_AUTH' => $this->sealedAuth(),
        ]);

        $this->assertSame(EncryptedPayloads::SEALED_TYPE, $response->headers->get('Content-Type'));
        $this->assertStringNotContainsString('export bytes', $response->baseResponse->getContent());
        @unlink($path);
    }

    public function test_a_plain_client_still_gets_a_plain_download(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'duitest');
        file_put_contents($path, 'export bytes');
        Route::get('/export', fn () => response()->download($path, 'a.xlsx'));

        $response = $this->call('GET', '/export');

        $this->assertSame('export bytes', $response->streamedContent());
        @unlink($path);
    }

    public function test_a_bad_server_private_key_fails_loudly(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PayloadCipher::forPeer(base64_encode('not a key'), self::$server['public']);
    }

    public function test_the_key_command_prints_both_env_lines(): void
    {
        $this->artisan('dynamic-ui:encryption-keys')
            ->expectsOutputToContain('DYNAMIC_UI_ENCRYPTION_PRIVATE_KEY=')
            ->expectsOutputToContain('NUXT_PUBLIC_DYNAMIC_UI_ENCRYPTION_PUBLIC_KEY=')
            ->assertSuccessful();
    }

    public function test_every_message_gets_its_own_iv(): void
    {
        $this->assertNotSame($this->cipher()->encrypt('same')['iv'], $this->cipher()->encrypt('same')['iv']);
    }
}
