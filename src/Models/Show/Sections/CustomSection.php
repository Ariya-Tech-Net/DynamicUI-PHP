<?php

namespace AriyaTech\DynamicUI\Models\Show\Sections;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\LucideIcons;
use JsonSerializable;

/**
 * A section the SERVER declares but the HOST renders — the show-page counterpart
 * of the form's {@see \AriyaTech\DynamicUI\Models\Form\Inputs\CustomComponentInput}.
 *
 *   CustomSection::make('order-timeline')
 *       ->title(trans('orders::show.timeline'))
 *       ->icon(LucideIcons::Clock)
 *       ->componentProps(['events' => $order->timeline]);
 *
 * The Nuxt layer renders nothing for it — it exposes a scoped `#custom-section`
 * slot on `DynamicShowComponent` carrying the section (its `component` tag, any
 * `componentProps`, and the optional `title`/`icon`). The host drops in whatever
 * component it likes and switches on `component`:
 *
 *   <DynamicShowComponent :show="show">
 *     <template #custom-section="{ section }">
 *       <OrderTimeline
 *         v-if="section.component === 'order-timeline'"
 *         v-bind="section.componentProps" />
 *     </template>
 *   </DynamicShowComponent>
 *
 * It keeps its **position** in the tab's section list — so a custom section sits
 * exactly where `->add()` put it, between two built-in sections if that is where
 * the server placed it. Use it for domain-specific visualisations (charts, maps,
 * timelines, …) the library has no built-in for.
 */
class CustomSection implements ShowSection, JsonSerializable {

    use SerializesToJson;

    public ?string $title = null;
    /** A Lucide name, or an image URL the frontend renders as an `<img>` (§6). */
    public LucideIcons|string|null $icon = null;

    /** @var array<string, mixed> */
    public array $componentProps = [];

    public function __construct(
        public string $component,
    ) {
    }

    /** @param string $component A free-form tag the host switches on inside its #custom-section slot. */
    public static function make(string $component): self
    {
        return new self($component);
    }

    public function title(?string $title): self
    {
        $this->title = $title;
        return $this;
    }

    public function icon(LucideIcons|string|null $icon): self
    {
        $this->icon = $icon;
        return $this;
    }

    /** @param array<string, mixed> $props */
    public function componentProps(array $props): self
    {
        $this->componentProps = $props;
        return $this;
    }

    public function toArray(): array
    {
        return array_filter([
            'type'           => 'custom',
            'title'          => $this->title,
            'icon'           => LucideIcons::nameOf($this->icon),
            'component'      => $this->component,
            'componentProps' => $this->componentProps ?: null,
        ], fn ($v) => $v !== null);
    }
}
