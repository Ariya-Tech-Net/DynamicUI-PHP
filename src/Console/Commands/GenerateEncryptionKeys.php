<?php

namespace AriyaTech\DynamicUI\Console\Commands;

use AriyaTech\DynamicUI\Support\Encryption\PayloadCipher;
use Illuminate\Console\Command;

/**
 * Print a new key pair for payload encryption (NUXT_INTEGRATION.md §17).
 *
 * Prints rather than writes: the two values belong in two different projects' env files,
 * and a command that edited `.env` would be overwriting the key open tabs still rely on.
 */
class GenerateEncryptionKeys extends Command
{
    protected $signature = 'dynamic-ui:encryption-keys';

    protected $description = 'Generate the key pair for DynamicUI payload encryption';

    public function handle(): int
    {
        $keys = PayloadCipher::generateKeyPair();

        $this->line('# Laravel .env. Keep this one secret, and never give it to the frontend.');
        $this->line("DYNAMIC_UI_ENCRYPTION_PRIVATE_KEY={$keys['private']}");
        $this->newLine();
        $this->line('# Nuxt .env. This one is public.');
        $this->line("NUXT_PUBLIC_DYNAMIC_UI_ENCRYPTION_PUBLIC_KEY={$keys['public']}");

        return self::SUCCESS;
    }
}
