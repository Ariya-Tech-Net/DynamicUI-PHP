# Encryption

Optional encryption of the traffic between the frontend and the API, on top of HTTPS. It's for
when something between them can read HTTPS, such as a CDN like Cloudflare, or logs along the
way. **It's off until you set the two keys, and removing them puts everything back as it was.**

The exact wire format is in `NUXT_INTEGRATION.md` §17.

---

## Turning it on

Run this **once**. It prints both keys as a matching pair:

```bash
php artisan dynamic-ui:encryption-keys
```

```env
# Laravel .env: secret, like APP_KEY. Never commit it or give it to the frontend.
DYNAMIC_UI_ENCRYPTION_PRIVATE_KEY=...

# Nuxt .env: public, and safe to ship to browsers.
NUXT_PUBLIC_DYNAMIC_UI_ENCRYPTION_PUBLIC_KEY=...
```

Set the Laravel key first, or the API can't read what Nuxt sends. Those are the only env values.
What gets encrypted is chosen on the settings screen.

## Choosing what to encrypt

While a key is set, the platform settings screen has an **Encryption** tab. Changes apply from the
next request, with no rebuild.

| Switch | Default | What it does |
|---|---|---|
| Encrypt requests and responses | On | Query strings, JSON bodies and JSON responses |
| Encrypt file uploads | Off | Multipart text fields and files. Each file is held in memory on both sides |
| Hide API paths | Off | Every call becomes `POST /api/_dui`, with its real method and path sealed |

A host with its own platform endpoint adds the tab's values to its payload:

```php
DynamicPlatform::make($name)->encryption($text, $multipart, $hidePaths);
```

This sends nothing when there's no key.

## Wiring a host's own HTTP client

The library's own requests are covered automatically. A client you wrote needs one line, listed
**after** whatever attaches the token, or the token goes out unsealed:

```ts
const encryption = useEncryptionHooks(); // from the layer, does nothing with no key

ofetch.create({
  onRequest: [addTokenAndLocale, encryption.onRequest],
  onResponse: [encryption.onResponse, finishLoadingBar],
});
```

Read and write tokens with `useAuthToken("panel_token")` instead of `useCookie`, and list the pages
that need a signed-in user:

```ts
// nuxt.config.ts
runtimeConfig: { public: { dynamicUi: {
  clientOnlyHosts: ["panel.example.com"],  // exact hostnames
  clientOnlyPaths: ["account"],            // first path segment, after an optional locale
} } }
```

## What changes while a key is set

| | With no key | With a key |
|---|---|---|
| Token | Cookie | `localStorage`, and sealed on every API call |
| Signed-in pages | Rendered on the server | Rendered in the browser, with a loading screen first |
| Public pages | Rendered on the server | The same |
| Replay protection | None | Every request has a single-use stamp |

Adding or removing the key moves the token across on the next visit, so nobody is signed out.

`localStorage` outlives the browser session, so **set a token expiry on the backend**. Scripts can
read the token, as they could the cookie, so XSS is no better or worse than before.

## How it works

1. The server has a fixed key pair. The browser makes a temporary one on each page load.
2. Each side combines its own private key with the other's public key (ECDH P-256), and both reach
   the same secret. The secret itself is never sent.
3. HKDF-SHA256 turns that secret into two AES-256-GCM keys, one for each direction.
4. Every message gets a random IV. A changed byte fails to decrypt, and the API answers `400`.
5. A middleware just after `HandleCors` restores the request, so controllers, auth and validation
   see an ordinary one and need no changes.

## Replay protection

Every request carries a sealed stamp with the time, a random id, the real method and path, and
hashes of the query, body and token. A captured request can't get a new stamp, because making one
takes the browser's private key. So it can only be re-sent as it was, and the API refuses a second
use, or a stamp attached to anything else.

- Ids are kept in the **default cache store, which every API server must share**.
- A stamp is good for 24 hours (`dynamic-ui.encryption.replay_window`). It's long on purpose: the id
  is what stops a replay, and a short window would lock out anyone whose clock is hours wrong.
- A request someone captured and **never delivered** can still be sent once within that window.

## What it does and doesn't protect

**A CDN or anything else on the network can still see:** visitor IPs, hosts, timing and sizes, page
URLs on a full load, public pages, files loaded by URL such as `<img src>`, and the path of the
first request of each page load, which is the public platform request.

**It doesn't replace:**

- **HTTPS.** Whoever can change your JavaScript in transit can swap the public key or steal
  passwords as they're typed. That includes the CDN itself, so this protects against its logs or a
  leak, not against the CDN attacking you.
- **Auth.** Anyone can encrypt to the public key, so a decrypted request says nothing about who sent it.
- **Secure code.** The browser's own user, and XSS, see everything before it's encrypted.

**If the private key leaks,** recorded traffic can be decrypted, so guard it like `APP_KEY`.

**It isn't end-to-end encryption.** The API decrypts everything, so it can't be the basis of a
private messenger on its own.

## Deploying

- CORS must allow `X-Dui-Encrypted`, `X-Dui-Key`, `X-Dui-Auth`, `X-Dui-Route` and `X-Dui-Stamp`, and
  `cors.paths` must cover `/api/_dui`. Laravel's default `allowed_headers: ['*']` is enough for the headers.
- With paths hidden, web server logs and CDN rules see one URL for every call.
- Changing the key pair gives open tabs `400`s until they reload, so deploy both sides together.

## When something goes wrong

| Symptom | Likely cause |
|---|---|
| Every request gets `400` | The two keys aren't a pair, or the page was open across a key change. Reload, then compare with a freshly generated pair |
| A CORS error in the browser, and the API looks unreachable | `cors.allowed_headers` or `cors.paths` doesn't cover the new headers or `/api/_dui` (see Deploying) |
| One user gets `400` on every request | Their device's clock is more than 24 hours wrong |
| Requests fail with a WebCrypto error | The page is on plain `http`. Browsers only allow this on HTTPS or localhost, and it fails rather than sending plaintext |
| A 500 from `Cache::add` | The default cache store is down, or its `cache` table is missing |
| The Encryption tab is missing | No key on the API, or a host with its own settings module hasn't added the three settings |
| The token shows up in `Authorization` | The host's client adds it after the hooks run. List `encryption.onRequest` last |

## Reading traffic while debugging

The browser's Network tab shows only ciphertext, on purpose. Either unset the public key locally, or
log in a controller, which always sees plaintext. For one captured production message, decrypt it on
the server with the private key and that request's `X-Dui-Key`:

```php
use AriyaTech\DynamicUI\Support\Encryption\PayloadCipher;

$private = config('dynamic-ui.encryption.private_key');

PayloadCipher::forPeer($private, $key)->decrypt($iv, $data);                    // a request
PayloadCipher::forPeer($private, $key, asServer: false)->decrypt($iv, $data);   // a response
```

## Turning it off

Remove `NUXT_PUBLIC_DYNAMIC_UI_ENCRYPTION_PUBLIC_KEY` and rebuild the frontend, then remove
`DYNAMIC_UI_ENCRYPTION_PRIVATE_KEY` from Laravel. Frontend first, or it sends what the API can no
longer read. The API then installs no middleware, sends no switches and shows no Encryption tab, and
the frontend goes back to plain requests, cookies and server rendering.
