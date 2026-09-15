<?php

namespace AriyaTech\DynamicUI\Models\Show;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\FormMethods;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\enums\TailwindClasses;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * A button on a detail page — at the page top, inside a list item, or on a
 * table. Either **emits an event** (`emitName`, the frontend handles it: confirm,
 * call an endpoint, refresh) or **links** to a `link` (navigate, or call with
 * `method`). Mirrors {@see \AriyaTech\DynamicUI\Models\Table\ColumnAction}.
 *
 *   ShowAction::emit(trans('orders::show.cancel'), 'cancelOrderClicked', LucideIcons::XCircle, TailwindClasses::TextDanger)
 *   ShowAction::link(trans('orders::show.edit'), route('nuxt_admin.orders.edit', $order), LucideIcons::Pen)
 */
class ShowAction implements Arrayable, JsonSerializable {

    use SerializesToJson;

    public function __construct(
        public string                  $label,
        // A Lucide name, or an image URL the frontend renders as an <img> (§6).
        public LucideIcons|string|null $icon = null,
        public ?string                 $emitName = null,
        public ?string                 $link = null,
        public ?FormMethods            $method = null,
        public ?TailwindClasses        $tailwindClasses = TailwindClasses::TextPrimary,
        /**
         * The colour to use on a DARK panel (§3.3). Derived from $tailwindClasses
         * when left null, so an existing caller needs no change.
         */
        public ?TailwindClasses        $darkTailwindClasses = null,
    ) {
        // Promoted properties are assigned before this body runs, so the derived
        // default is applied here rather than in the signature (where it could not
        // reference another parameter).
        $this->darkTailwindClasses ??= $this->tailwindClasses?->dark();
    }

    /** A button that emits a frontend event (the SPA decides what to do). */
    public static function emit(string $label, string $event, LucideIcons|string|null $icon = null, TailwindClasses $color = TailwindClasses::TextPrimary, ?TailwindClasses $darkColor = null): self
    {
        return new self(label: $label, icon: $icon, emitName: $event, tailwindClasses: $color, darkTailwindClasses: $darkColor);
    }

    /** A button that navigates to / calls a URL (optionally with an HTTP method). */
    public static function link(string $label, string $url, LucideIcons|string|null $icon = null, ?FormMethods $method = null, TailwindClasses $color = TailwindClasses::TextPrimary, ?TailwindClasses $darkColor = null): self
    {
        return new self(label: $label, icon: $icon, link: $url, method: $method, tailwindClasses: $color, darkTailwindClasses: $darkColor);
    }

    public function icon(LucideIcons|string|null $icon): self
    {
        $this->icon = $icon;
        return $this;
    }

    public function color(TailwindClasses $color): self
    {
        $this->tailwindClasses = $color;
        // Re-derive: a colour set after construction would otherwise keep the dark
        // counterpart of the colour it replaced.
        $this->darkTailwindClasses = $color->dark();
        return $this;
    }

    /** Override the derived dark-mode colour. */
    public function darkColor(?TailwindClasses $color): self
    {
        $this->darkTailwindClasses = $color;
        return $this;
    }

    public function method(FormMethods $method): self
    {
        $this->method = $method;
        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'label'           => $this->label,
            'icon'            => LucideIcons::nameOf($this->icon),
            'emitName'        => $this->emitName,
            'link'            => $this->link,
            'method'          => $this->method?->value,
            'tailwindClasses' => $this->tailwindClasses?->value,
            'darkTailwindClasses' => $this->darkTailwindClasses?->value,
        ], fn ($v) => $v !== null);
    }
}
