<?php

namespace AriyaTech\DynamicUI\Contracts;

/**
 * Resolves which languages the toolkit builds per-language fields for.
 *
 * DynamicUI is translation-agnostic: it only needs the list of enabled language
 * short-codes (and which one is the default). The host application binds an
 * implementation — a config-backed default ships with the package
 * ({@see \AriyaTech\DynamicUI\Support\ConfigLanguageResolver}); apps with their
 * own language store bind an adapter over it.
 */
interface LanguageResolver
{
    /**
     * Enabled language short-codes, e.g. ['en', 'ar', 'tr'].
     *
     * @return array<int, string>
     */
    public function enabled(): array;

    /** The default language short-code, e.g. 'en'. */
    public function default(): ?string;
}
