<?php

namespace AriyaTech\DynamicUI\Http\Middleware;

use AriyaTech\DynamicUI\Support\Encryption\PayloadCipher;
use AriyaTech\DynamicUI\Support\Encryption\PayloadDecryptionException;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\FileBag;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Decrypts an encrypted request and encrypts its JSON response (NUXT_INTEGRATION.md §17).
 *
 * Installed GLOBALLY and just after HandleCors, only when `dynamic-ui.encryption.private_key`
 * is set. That early so TrimStrings, ConvertEmptyStringsToNull and everything after them see
 * the same plaintext they would have seen had the request never been encrypted.
 *
 * It NEGOTIATES per request rather than demanding encryption, because a host's API
 * also serves things that hold no key: a login call made outside the layer, a mobile
 * app, a webhook. A request with no envelope passes through; a response is encrypted
 * only when the request carried the X-Dui-Encrypted or X-Dui-Auth header.
 *
 * Encryption is therefore not access control. Anything that matters still belongs
 * behind the route's own auth and validation.
 */
class EncryptedPayloads
{
    public const HEADER = 'X-Dui-Encrypted';
    public const KEY_HEADER = 'X-Dui-Key';
    public const AUTH_HEADER = 'X-Dui-Auth';
    public const ROUTE_HEADER = 'X-Dui-Route';
    public const STAMP_HEADER = 'X-Dui-Stamp';
    public const TUNNEL_PATH = 'api/_dui';
    public const MARKER = '_dui_enc';
    public const SEALED_TYPE = 'application/vnd.dui-sealed';

    private ?PayloadCipher $cipher = null;
    private ?string $clientKey = null;

    public function handle(Request $request, Closure $next): mixed
    {
        // A browser's preflight repeats the URL, query token included, but never sends
        // custom headers, so there is no client key to decrypt with. Refusing it would
        // block every encrypted request that has a query string. HandleCors normally
        // answers first; this covers a path outside its `paths` config.
        if ($request->isMethod('OPTIONS'))
        {
            return $next($request);
        }

        $tempFiles = [];

        // Reset because a long-lived worker (Octane) may reuse this instance.
        $this->cipher = null;
        $this->clientKey = $request->headers->get(self::KEY_HEADER);

        // A sealed token ALWAYS gets an encrypted response. Otherwise someone who captured
        // X-Dui-Auth and X-Dui-Key could re-send them without X-Dui-Encrypted and read the
        // answer in plaintext, which would make sealing the token pointless.
        $encryptResponse = $request->headers->has(self::HEADER)
            || $request->headers->has(self::AUTH_HEADER)
            || $request->headers->has(self::ROUTE_HEADER);

        try
        {
            // Before the controller runs: a client asking for an encrypted response with
            // an unusable key must not get its side effects and then an error.
            if ($encryptResponse)
            {
                $this->cipher();
            }

            $this->restoreRoute($request);
            $this->verifyStamp($request);
            $this->restoreAuthorization($request);
            $this->decryptRequest($request, $tempFiles);
        }
        catch (PayloadDecryptionException)
        {
            $this->removeFiles($tempFiles);

            // Deliberately generic and plain: the sender may not share our key, so an
            // encrypted answer would be unreadable, and detail would only help probing.
            return response()->json(['message' => 'The encrypted request could not be decrypted.'], 400);
        }

        try
        {
            $response = $next($request);
        }
        finally
        {
            // Same lifetime PHP gives a native upload. A host that kept the file has
            // already moved or copied it by now.
            $this->removeFiles($tempFiles);
        }

        return $encryptResponse ? $this->encryptResponse($response) : $response;
    }

    /**
     * Turn a tunnelled request back into the one it stands for (§17.5).
     *
     * With hidden paths every call arrives as `POST /api/_dui`, and the real method and
     * path travel sealed in X-Dui-Route. This runs before routing, so the matched route's
     * own middleware, auth and throttling apply exactly as on a direct request: nothing
     * here grants access to anything the caller could not have requested directly.
     *
     * initialize() because Symfony caches the path and method it has already resolved, and
     * HandleCors asked for them before this ran.
     */
    private function restoreRoute(Request $request): void
    {
        $sealed = $request->headers->get(self::ROUTE_HEADER);

        if (blank($sealed))
        {
            return;
        }

        if (trim($request->getPathInfo(), '/') !== self::TUNNEL_PATH)
        {
            throw new PayloadDecryptionException('A sealed route outside the tunnel.');
        }

        $route = $this->cipher()->decryptToken($sealed);

        if (! preg_match('#^(GET|HEAD|POST|PUT|PATCH|DELETE) (/[^\s?\#]*)$#', $route, $match))
        {
            throw new PayloadDecryptionException('Malformed sealed route.');
        }

        $query = (string) $request->server->get('QUERY_STRING', '');

        $request->server->set('REQUEST_METHOD', $match[1]);
        $request->server->set('REQUEST_URI', $match[2] . ($query !== '' ? '?' . $query : ''));

        $request->initialize(
            $request->query->all(),
            $request->request->all(),
            $request->attributes->all(),
            $request->cookies->all(),
            $request->files->all(),
            $request->server->all(),
            $request->getContent(),
        );
    }

    /**
     * Refuse a replayed or altered request (§17.8).
     *
     * Every request under a client key carries a stamp, sealed under that key: the time, a
     * random id, the real method and path, and hashes of the sealed query, body and token.
     * Someone who captured a request cannot make a new stamp, because that takes the
     * client's private key, which never leaves its browser. So they can only re-send the
     * old one, and it is good for one use, on that one request.
     *
     * Their own key pair gets them nowhere: the captured token and body were sealed for the
     * original key, and do not open under another.
     *
     * The window is long on purpose. It only bounds how long ids are remembered, since
     * within it the id already stops a replay, and a short one would lock out every user
     * whose clock is a few hours wrong.
     *
     * A signed-out GET is not remembered: anyone can make one of those from scratch, so
     * storing them would only let a stranger fill the cache.
     */
    private function verifyStamp(Request $request): void
    {
        if (blank($this->clientKey))
        {
            return;
        }

        $sealed = (string) $request->headers->get(self::STAMP_HEADER);

        if ($sealed === '')
        {
            throw new PayloadDecryptionException('A request under a client key with no stamp.');
        }

        $stamp = json_decode($this->cipher()->decryptToken($sealed), true);

        foreach (['n', 'm', 'p', 'q', 'b', 'a'] as $field)
        {
            if (! is_string($stamp[$field] ?? null))
            {
                throw new PayloadDecryptionException('Malformed stamp.');
            }
        }

        $window = (int) config('dynamic-ui.encryption.replay_window', 86400);
        $method = $request->getRealMethod();
        $auth = (string) $request->headers->get(self::AUTH_HEADER);
        $query = $request->query->all()[self::MARKER] ?? '';

        $intact = is_int($stamp['t'] ?? null)
            && abs(time() - $stamp['t']) <= $window
            && preg_match('/^[0-9a-f]{32}$/', $stamp['n'])
            && $stamp['m'] === $method
            && str_ends_with($request->getPathInfo(), $stamp['p'])
            && hash_equals($stamp['q'], $this->stampHash(is_string($query) ? $query : ''))
            && hash_equals($stamp['b'], $this->stampHash($this->sealedBody($request)))
            && hash_equals($stamp['a'], $this->stampHash($auth));

        if (! $intact)
        {
            throw new PayloadDecryptionException('A stamp that does not match its request.');
        }

        if ($auth === '' && in_array($method, ['GET', 'HEAD'], true))
        {
            return;
        }

        // Twice the window: a stamp can be dated that far ahead of its first use.
        if (! Cache::add('dui-stamp:' . $stamp['n'], 1, $window * 2))
        {
            throw new PayloadDecryptionException('A stamp that was already used.');
        }
    }

    private function stampHash(string $value): string
    {
        return $value === '' ? '' : hash('sha256', $value);
    }

    /** The sealed `data` of an encrypted JSON or multipart body, or '' for any other body. */
    private function sealedBody(Request $request): string
    {
        $envelope = $request->isJson()
            ? json_decode((string) $request->getContent(), true)
            : $request->request->all();

        return $this->isEnvelope($envelope) ? $envelope['data'] : '';
    }

    /**
     * Put a sealed bearer token back where auth guards read it.
     *
     * The server bag as well as the header bag: decryptJsonBody() re-initialises the
     * request, which rebuilds its headers from the server bag.
     */
    private function restoreAuthorization(Request $request): void
    {
        $sealed = $request->headers->get(self::AUTH_HEADER);

        if (blank($sealed))
        {
            return;
        }

        $authorization = $this->cipher()->decryptToken($sealed);

        if (preg_match('/[\r\n]/', $authorization))
        {
            throw new PayloadDecryptionException('Malformed sealed authorization.');
        }

        $request->server->set('HTTP_AUTHORIZATION', $authorization);
        $request->headers->set('Authorization', $authorization);
    }

    /** @param list<string> $tempFiles filled with what this request wrote to disk */
    private function decryptRequest(Request $request, array &$tempFiles): void
    {
        $token = $request->query->all()[self::MARKER] ?? null;

        if (is_string($token))
        {
            $query = [];
            $plain = $this->cipher()->decryptToken($token);
            // parse_str so `a[b]=1` nests exactly as a native query string does.
            parse_str($plain, $query);

            // replace() and not a new bag: on a GET, `$request->request` IS this
            // object, so `$request->input()` keeps working.
            $request->query->replace($query);
            $request->server->set('QUERY_STRING', $plain);
        }

        if ($request->isJson())
        {
            $this->decryptJsonBody($request);
        }
        elseif (str_starts_with(strtolower((string) $request->headers->get('Content-Type')), 'multipart/form-data'))
        {
            $this->decryptMultipartBody($request, $tempFiles);
        }
    }

    private function decryptJsonBody(Request $request): void
    {
        $envelope = json_decode((string) $request->getContent(), true);

        if (! $this->isEnvelope($envelope))
        {
            return;
        }

        $plain = $this->cipher()->decrypt($envelope['iv'], $envelope['data']);
        $data = (array) json_decode($plain, true);

        // initialize() is the only public way to replace the raw body, so a host
        // reading getContent() gets the plaintext rather than the envelope.
        $request->initialize(
            $request->query->all(),
            [],
            $request->attributes->all(),
            $request->cookies->all(),
            $request->files->all(),
            $request->server->all(),
            $plain,
        );
        $request->setJson(new InputBag($data));
        $request->request = $request->json();
    }

    /** @param list<string> $tempFiles */
    private function decryptMultipartBody(Request $request, array &$tempFiles): void
    {
        $envelope = $request->request->all();

        if (! $this->isEnvelope($envelope))
        {
            return;
        }

        $payload = json_decode($this->cipher()->decrypt($envelope['iv'], $envelope['data']), true);

        if (! is_array($payload) || ! is_array($payload['fields'] ?? null) || ! is_array($payload['files'] ?? null))
        {
            throw new PayloadDecryptionException('Malformed encrypted multipart payload.');
        }

        $fields = [];

        foreach ($payload['fields'] as $field)
        {
            if (! is_string($field[0] ?? null) || ! is_string($field[1] ?? null))
            {
                throw new PayloadDecryptionException('Malformed encrypted multipart field.');
            }

            $this->assignPath($fields, $field[0], $field[1]);
        }

        $files = [];

        foreach ($payload['files'] as $meta)
        {
            $this->assignPath($files, (string) ($meta['field'] ?? ''), $this->decryptFile($request, $meta, $tempFiles));
        }

        $request->request->replace($fields);
        $request->files = new FileBag($files);

        // HandleCors asked for the method before this ran, so it is cached as POST while
        // the `_method` spoof was still inside the ciphertext. setMethod() clears that
        // cache; Laravel's own override then reads the field from the bag just filled,
        // exactly as it would on an unencrypted POST.
        $request->setMethod($request->getRealMethod());
    }

    /** @param list<string> $tempFiles */
    private function decryptFile(Request $request, mixed $meta, array &$tempFiles): UploadedFile
    {
        // Anyone can encrypt to the public key (§17), so decrypting proves nothing about
        // who wrote this: these values get the same distrust as any other request body.
        $part = $meta['part'] ?? null;
        $name = $meta['name'] ?? 'file';
        $type = $meta['type'] ?? null;

        if (! is_string($part) || ! preg_match('/^_dui_file_\d+$/', $part)
            || ! is_string($name)
            || ($type !== null && ! is_string($type)))
        {
            throw new PayloadDecryptionException('Malformed encrypted file metadata.');
        }

        $sealed = $request->files->get($part);

        if (! $sealed instanceof \Symfony\Component\HttpFoundation\File\UploadedFile)
        {
            throw new PayloadDecryptionException('Missing encrypted file part.');
        }

        // A failed upload (usually over upload_max_filesize) is not a decryption problem.
        // Handed on as it is, so the validator answers with the same readable 422 an
        // unencrypted upload gets.
        if (! $sealed->isValid())
        {
            return UploadedFile::createFromBase($sealed);
        }

        $path = tempnam(sys_get_temp_dir(), 'dui');
        $tempFiles[] = $path;
        file_put_contents($path, $this->cipher()->decryptBinary((string) file_get_contents($sealed->getPathname())));

        // `test: true` because this file did not arrive through PHP's upload handling,
        // so is_uploaded_file() is false and the `file` validation rule would refuse it.
        // The Illuminate class, so createFromBase() keeps this instance and that flag.
        return new UploadedFile($path, $name, $type ?: null, UPLOAD_ERR_OK, true);
    }

    /**
     * Set `items[0][name]` in a nested array, the way PHP parses a multipart field name.
     * Not parse_str(): one call per field would need `max_input_vars` on every form, and
     * it cannot place an UploadedFile.
     */
    private function assignPath(array &$target, string $name, mixed $value): void
    {
        if (! preg_match('/^([^\[\]]+)((?:\[[^\[\]]*\])*)$/', $name, $match))
        {
            throw new PayloadDecryptionException('Malformed encrypted multipart field name.');
        }

        preg_match_all('/\[([^\[\]]*)\]/', $match[2], $segments);

        $cursor = &$target;

        foreach ([$match[1], ...$segments[1]] as $segment)
        {
            if (! is_array($cursor))
            {
                $cursor = [];
            }

            if ($segment === '')
            {
                $cursor[] = null;
                $segment = array_key_last($cursor);
            }

            $cursor = &$cursor[$segment];
        }

        $cursor = $value;
    }

    private function encryptResponse(mixed $response): mixed
    {
        if (! $response instanceof Response)
        {
            return $response;
        }

        if ($response instanceof BinaryFileResponse || $response instanceof StreamedResponse)
        {
            return $this->encryptDownload($response);
        }

        // Tells a shared cache the two variants differ, whatever this one turns out to be.
        $response->headers->set('Vary', self::HEADER, false);

        $content = $response->getContent();

        if (! is_string($content) || $content === ''
            || ! str_contains(strtolower((string) $response->headers->get('Content-Type')), 'json'))
        {
            return $response;
        }

        $response->setContent(json_encode([self::MARKER => 1, ...$this->cipher()->encrypt($content)]));
        $response->headers->remove('Content-Length');

        return $response;
    }

    /**
     * A file download (a table export), sealed whole as `<content type>\n<bytes>`.
     *
     * The type goes inside so the wire does not say what the file is, and the filename is
     * dropped for the same reason: the caller that asked for the file names it. The outer
     * type is readable across origins with no CORS setup, unlike a custom header, so it is
     * how the frontend recognises this.
     *
     * sendContent() into a buffer rather than reading the file, because a BinaryFileResponse
     * deletes its temporary file there, and an export must not stay on disk in plaintext.
     * The whole file is held in memory while this runs.
     */
    private function encryptDownload(Response $response): Response
    {
        $type = (string) $response->headers->get('Content-Type', 'application/octet-stream');

        ob_start();

        try
        {
            $response->sendContent();
        }
        finally
        {
            $content = (string) ob_get_clean();
        }

        $sealed = new Response($this->cipher()->encryptBinary($type . "\n" . $content), $response->getStatusCode());
        $sealed->headers->set('Content-Type', self::SEALED_TYPE);
        $sealed->headers->set('Vary', self::HEADER, false);

        return $sealed;
    }

    private function isEnvelope(mixed $value): bool
    {
        return is_array($value)
            && (int) ($value[self::MARKER] ?? 0) === 1
            && is_string($value['iv'] ?? null)
            && is_string($value['data'] ?? null);
    }

    /**
     * Built on first use, so a bad private key breaks encrypted traffic loudly and leaves
     * the API's plain clients working. It can never degrade to sending plaintext: this
     * throws before a response goes out.
     *
     * @throws PayloadDecryptionException when the client sent no usable public key
     */
    private function cipher(): PayloadCipher
    {
        if ($this->cipher)
        {
            return $this->cipher;
        }

        if (blank($this->clientKey))
        {
            throw new PayloadDecryptionException('Encrypted request without a client key.');
        }

        return $this->cipher = PayloadCipher::forPeer((string) config('dynamic-ui.encryption.private_key'), $this->clientKey);
    }

    /** @param list<string> $paths */
    private function removeFiles(array $paths): void
    {
        foreach ($paths as $path)
        {
            if (is_file($path))
            {
                unlink($path);
            }
        }
    }
}
