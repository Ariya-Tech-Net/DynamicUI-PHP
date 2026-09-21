<?php

namespace AriyaTech\DynamicUI\enums;

/**
 * What the frontend should re-fetch after a response (NUXT_INTEGRATION.md §15).
 *
 * Some mutations change things that live OUTSIDE the screen that made them. An
 * admin saving the theme has just changed the brand every page paints with; one
 * toggling a module has changed the sidebar. The response that says "saved" is
 * the only moment the frontend can know, and without a flag the user sees the
 * old logo until they happen to reload — which reads as the save not having
 * worked.
 *
 * Attach it with {@see \AriyaTech\DynamicUI\Concerns\RefreshesApp}:
 *
 *   return response()->json(
 *       $this->withRefresh(['message' => __('Saved')], AppRefresh::Platform)
 *   );
 *
 * ── Prefer the narrowest one that works ────────────────────────────────────
 * `Platform` is one cheap public request and repaints in place. `App` throws
 * away every store, every open modal and any unsaved input on the page. Reach
 * for `App` only when something structural changed — a locale set, a panel mode
 * — and never as a way of avoiding working out what actually needs refreshing.
 */
enum AppRefresh: string {
    /**
     * Re-request the §11 platform endpoint: name, icon, favicon, colours.
     *
     * The frontend repaints from the new payload without a navigation, because
     * the head injection that carries the brand is reactive.
     */
    case Platform = 'platform';

    /**
     * Re-fetch the session — the signed-in user and the sidebar (§9.6).
     *
     * For a change to permissions or nav that the current page should survive.
     */
    case Session = 'session';

    /**
     * Full app reload.
     *
     * The blunt one. Everything in memory goes, including unsaved input on other
     * tabs of the same form — so it is the right answer for a locale or panel-mode
     * change and the wrong one for anything a narrower case covers.
     */
    case App = 'app';
}
