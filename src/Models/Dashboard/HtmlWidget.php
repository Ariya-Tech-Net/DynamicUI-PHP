<?php

namespace AriyaTech\DynamicUI\Models\Dashboard;

/**
 * Server-authored markup in a dashboard card — an announcement, a summary
 * paragraph, a table the backend already renders elsewhere (NUXT_INTEGRATION.md §12.6).
 *
 *   HtmlWidget::make('<p>Clinic closed on <strong>Friday</strong>.</p>')
 *       ->title('Notice')
 *       ->half();
 *
 * SANITIZED by the frontend against an allowlist before it reaches `v-html`,
 * exactly as an `html` dynamic page is (§10) — scripts, event handlers, `style`
 * attributes and `javascript:` URLs do not survive. Do not ship anything that
 * depends on them; it will silently not appear.
 */
class HtmlWidget extends DashboardWidget {

    public function __construct(
        public string $html = '',
    ) {
    }

    public static function make(string $html): self
    {
        return new self($html);
    }

    public function type(): string
    {
        return 'html';
    }

    protected function content(): array
    {
        return ['html' => $this->html];
    }
}
