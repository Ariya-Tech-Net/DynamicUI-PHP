<?php

namespace AriyaTech\DynamicUI\Concerns;

use AriyaTech\DynamicUI\enums\AppRefresh;

/**
 * Attach a "re-fetch this afterwards" flag to a response (NUXT_INTEGRATION.md §15).
 *
 *   use RefreshesApp;
 *
 *   return $this->jsonResponse(
 *       $this->withRefresh(['message' => __('Saved')], AppRefresh::Platform)
 *   );
 *
 *   // Several, when one save moved more than one thing:
 *   $this->withRefresh($payload, AppRefresh::Platform, AppRefresh::Session);
 *
 * ── Why a helper rather than just writing the key ──────────────────────────
 * Because the key has to be spelled the same everywhere, and it is the sort of
 * thing that gets typed as `"refresh" => "Platform"` once and then silently
 * never fires — the frontend validates the value against a known list and
 * ignores anything else, which is the correct behaviour for a payload a client
 * controls and a terrible way to find a typo. Going through the enum means the
 * typo is a PHP error instead.
 *
 * It is deliberately a trait on the RESPONSE and not a property of a form or a
 * table: whether a save needs the brand re-fetched depends on what was saved,
 * not on what the screen looks like, and the schema has no way to know.
 */
trait RefreshesApp {

    /**
     * Merge a `refresh` key into a response payload.
     *
     * Emits a STRING for one target and a LIST for several. Both are accepted by
     * the frontend; the single-string form is what a hand-written response is
     * most likely to carry, so normalising everything to an array here would
     * make the common case read worse for no gain.
     *
     * Passing none returns the payload untouched — so a caller can compute the
     * targets conditionally without branching around this call:
     *
     *   $this->withRefresh($payload, ...($brandChanged ? [AppRefresh::Platform] : []))
     */
    protected function withRefresh(array $payload, AppRefresh ...$targets): array
    {
        if (!$targets)
        {
            return $payload;
        }

        // Unique and re-indexed: a caller spreading two computed lists can
        // legitimately hand us the same target twice, and a JSON array with a
        // hole in its keys encodes as an object.
        $values = array_values(array_unique(
            array_map(static fn (AppRefresh $target) => $target->value, $targets),
        ));

        $payload['refresh'] = count($values) === 1 ? $values[0] : $values;

        return $payload;
    }
}
