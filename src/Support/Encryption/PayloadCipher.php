<?php

namespace AriyaTech\DynamicUI\Support\Encryption;

use InvalidArgumentException;

/**
 * AES-256-GCM under a key agreed per client with ECDH P-256 (NUXT_INTEGRATION.md §17).
 * The frontend twin is `core/utils/payloadCipher.ts`; the two must agree byte for byte.
 *
 * The server holds a private key and the frontend ships only the public half, so reading
 * the app's JavaScript does not let anyone decrypt captured traffic. Each client generates
 * its own temporary pair, and both sides reach the same AES key from their own private key
 * and the other's public key.
 *
 * P-256 rather than X25519 because every browser's WebCrypto supports it.
 *
 * GCM rather than CBC because it is authenticated: a flipped byte fails to decrypt,
 * rather than decrypting to garbage a controller then acts on.
 *
 * The IV is RANDOM PER MESSAGE and travels with it. It is not a secret, but it must
 * never repeat under one key: a reused GCM IV reveals the XOR of the two plaintexts
 * and lets a third party forge messages. So there is deliberately no setting for it.
 *
 * WebCrypto appends the 16-byte tag to the ciphertext, and openssl hands it back
 * separately, so this class joins and splits them to match the wire format.
 */
final class PayloadCipher
{
    private const CIPHER = 'aes-256-gcm';
    private const CURVE = 'prime256v1';
    private const HKDF_INFO_REQUEST = 'dynamic-ui request v1';
    private const HKDF_INFO_RESPONSE = 'dynamic-ui response v1';
    private const IV_BYTES = 12;
    private const TAG_BYTES = 16;

    /**
     * Each direction has its OWN AES key, so a captured response cannot be sent back as
     * a request: it fails authentication under the request key.
     *
     * @param string $sealKey the raw 32-byte AES key this side encrypts with
     * @param string $openKey the raw 32-byte AES key this side decrypts with
     */
    private function __construct(private string $sealKey, private string $openKey)
    {
    }

    /**
     * A new pair, in the two formats the env files take: the private key as base64 of its
     * PEM, the public key as base64 of its DER, which WebCrypto imports as `spki`.
     *
     * @return array{private: string, public: string}
     */
    public static function generateKeyPair(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => self::CURVE]);

        if ($key === false || ! openssl_pkey_export($key, $pem))
        {
            throw new InvalidArgumentException('This PHP build could not generate a P-256 key: ' . openssl_error_string());
        }

        $public = openssl_pkey_get_details($key)['key'];

        return [
            'private' => base64_encode($pem),
            'public'  => preg_replace('/-----[^-]+-----|\s/', '', $public),
        ];
    }

    /**
     * The cipher shared with the holder of `$peerPublicKey`.
     *
     * @param string $privateKey    base64 of a PEM private key; a bad one is OUR misconfiguration
     * @param string $peerPublicKey base64 of a DER public key; a bad one is the CLIENT's fault
     * @param bool   $asServer      false plays the client's side, which only a test needs
     *
     * @throws PayloadDecryptionException when the peer's key is not usable
     */
    public static function forPeer(string $privateKey, string $peerPublicKey, bool $asServer = true): self
    {
        $pem = base64_decode(trim($privateKey), true);
        $private = $pem === false ? false : openssl_pkey_get_private($pem);

        if ($private === false || (openssl_pkey_get_details($private)['ec']['curve_name'] ?? null) !== self::CURVE)
        {
            throw new InvalidArgumentException(
                'dynamic-ui.encryption.private_key is not a valid key. Generate a pair with: php artisan dynamic-ui:encryption-keys'
            );
        }

        $der = base64_decode($peerPublicKey, true);
        $public = $der === false ? false : openssl_pkey_get_public(
            "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n"
        );

        // The curve is checked explicitly: this value comes from a request header.
        if ($public === false || (openssl_pkey_get_details($public)['ec']['curve_name'] ?? null) !== self::CURVE)
        {
            throw new PayloadDecryptionException('Unusable client public key.');
        }

        $shared = openssl_pkey_derive($public, $private);

        if ($shared === false)
        {
            throw new PayloadDecryptionException('Key agreement failed.');
        }

        $request = hash_hkdf('sha256', $shared, 32, self::HKDF_INFO_REQUEST);
        $response = hash_hkdf('sha256', $shared, 32, self::HKDF_INFO_RESPONSE);

        return $asServer ? new self($response, $request) : new self($request, $response);
    }

    /** @return array{iv: string, data: string} both base64 */
    public function encrypt(string $plaintext): array
    {
        $sealed = $this->seal($plaintext);

        return [
            'iv'   => base64_encode(substr($sealed, 0, self::IV_BYTES)),
            'data' => base64_encode(substr($sealed, self::IV_BYTES)),
        ];
    }

    /** @throws PayloadDecryptionException */
    public function decrypt(string $iv, string $data): string
    {
        $iv = base64_decode($iv, true);
        $data = base64_decode($data, true);

        if ($iv === false || $data === false)
        {
            throw new PayloadDecryptionException('Malformed base64 in an encrypted payload.');
        }

        return $this->open($iv . $data);
    }

    /** The `<iv>.<data>` base64url token a query string travels as. @throws PayloadDecryptionException */
    public function decryptToken(string $token): string
    {
        $parts = explode('.', $token);

        if (count($parts) !== 2)
        {
            throw new PayloadDecryptionException('Malformed encrypted query token.');
        }

        return $this->decrypt(strtr($parts[0], '-_', '+/'), strtr($parts[1], '-_', '+/'));
    }

    /** iv + ciphertext + tag as one binary string: an encrypted download, without base64's extra third. */
    public function encryptBinary(string $plaintext): string
    {
        return $this->seal($plaintext);
    }

    /** iv + ciphertext + tag as one binary string: an encrypted upload's file part. @throws PayloadDecryptionException */
    public function decryptBinary(string $sealed): string
    {
        return $this->open($sealed);
    }

    private function seal(string $plaintext): string
    {
        $iv = random_bytes(self::IV_BYTES);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $this->sealKey, OPENSSL_RAW_DATA, $iv, $tag, '', self::TAG_BYTES);

        return $iv . $ciphertext . $tag;
    }

    private function open(string $sealed): string
    {
        if (strlen($sealed) < self::IV_BYTES + self::TAG_BYTES)
        {
            throw new PayloadDecryptionException('Encrypted payload is too short.');
        }

        $plaintext = openssl_decrypt(
            substr($sealed, self::IV_BYTES, -self::TAG_BYTES),
            self::CIPHER,
            $this->openKey,
            OPENSSL_RAW_DATA,
            substr($sealed, 0, self::IV_BYTES),
            substr($sealed, -self::TAG_BYTES),
        );

        if ($plaintext === false)
        {
            throw new PayloadDecryptionException('Encrypted payload failed authentication.');
        }

        return $plaintext;
    }
}
