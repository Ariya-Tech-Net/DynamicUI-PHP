<?php

namespace AriyaTech\DynamicUI\Models\Form;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\Support\DevMode;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * A form page split into tabs, each tab carrying its own {@see DynamicForm}
 * (its own submit link, method and fields). The editable counterpart of
 * {@see \AriyaTech\DynamicUI\Models\Show\DynamicShow}: where DynamicShow tabs hold
 * read-only sections, a TabbedForm's tabs hold independent forms.
 *
 *   TabbedForm::make($patient->name, trans('patient::form.edit_patient'), LucideIcons::User)
 *       ->tab(FormTab::make('public', trans('patient::form.public_data'), $editForm, LucideIcons::IdCard))
 *       ->tab(FormTab::make('records', trans('clinic::record.record'), $recordForm, LucideIcons::FileText));
 */
class TabbedForm implements Arrayable, JsonSerializable {

    use SerializesToJson;

    /** @var FormTab[] */
    public array $tabs = [];

    /**
     * Whether the frontend shows the batch "Save all" button above the tabs — it
     * submits every tab in order and marks each one done/failed. ON by default;
     * turn it off for a page whose tabs must be saved deliberately one at a time
     * (e.g. a tab that emails the customer on save).
     */
    public bool $saveAll = true;

    public function __construct(
        public string       $title,
        public ?string      $subtitle = null,
        public ?LucideIcons $icon = null,
        // A hex colour or image URL painted behind the whole tabbed page (§2.16).
        public ?string      $background = null,
    ) {
    }

    public static function make(string $title, ?string $subtitle = null, ?LucideIcons $icon = null, ?string $background = null): self
    {
        return new self($title, $subtitle, $icon, $background);
    }

    /** Show (default) or hide the batch "Save all" button above the tabs. */
    public function saveAll(bool $enabled = true): self
    {
        $this->saveAll = $enabled;
        return $this;
    }

    /**
     * A backdrop for this page: a hex colour (`#0f172a`, `#fff`) or an image URL
     * under the same rules an icon uses — absolute `http(s)`, a base64
     * `data:image/…`, or a root-relative path. The frontend VALIDATES it before it
     * reaches the style attribute and ignores anything else, so an unrecognised
     * value degrades to the default surface rather than breaking the page.
     */
    public function background(?string $background): self
    {
        $this->background = $background;
        return $this;
    }

    public function tab(FormTab $tab): self
    {
        $this->tabs[] = $tab;
        return $this;
    }

    public function addMany(iterable $tabs): self
    {
        foreach ($tabs as $tab)
        {
            if ($tab instanceof FormTab)
            {
                $this->tabs[] = $tab;
            }
        }
        return $this;
    }

    public function toArray(): array
    {
        if (DevMode::isActive())
        {
            $fields = [];
            foreach ($this->tabs as $tab)
            {
                $fields = array_merge($fields, $tab->form->toArray());
            }
            return $fields;
        }

        return array_filter([
            'title'    => $this->title,
            'subtitle' => $this->subtitle,
            'icon'     => $this->icon?->value,
            'background' => $this->background,
            // Always emitted (not stripped like the nullable keys): the frontend
            // defaults it to true, so only an explicit `false` matters — but
            // sending it either way keeps the payload self-describing.
            'saveAll'  => $this->saveAll,
            'tabs'     => array_map(fn (FormTab $t) => $t->toArray(), $this->tabs),
        ], fn ($v) => $v !== null);
    }
}
