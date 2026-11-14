<?php

namespace AriyaTech\DynamicUI\Models\Table;

use AriyaTech\DynamicUI\enums\FormMethods;
use AriyaTech\DynamicUI\enums\LucideIcons;
use AriyaTech\DynamicUI\enums\TailwindClasses;
use Illuminate\Support\Str;

class ColumnAction {
    const deleteButtonClickedEventName = "deleteButtonClicked";


    public ?string $link = null;
    public ?string $emitName = null;
    public ?LucideIcons $iconName = LucideIcons::Pen;
    public ?string $label = null;
    public ?TailwindClasses $tailwindClasses = TailwindClasses::TextPrimary;
    /**
     * The colour to use on a DARK panel (§3.3). Left null it is derived from
     * `$tailwindClasses` via {@see TailwindClasses::dark()}, so every existing
     * caller gets a legible dark mode without passing anything; pass a value to
     * override that, or `TailwindClasses::TextPrimary` to opt out (primary is
     * already mode-aware on the frontend, so it maps to nothing).
     */
    public ?TailwindClasses $darkTailwindClasses = null;
    /**
     * Hover text for an ICON-ONLY action (§3.3). The frontend already names the
     * common row buttons (Eye, Pencil, Trash…), so this is for anything else — an
     * icon button with no name has no tooltip and is read out as just "button".
     */
    public ?string $tooltip = null;
    /**
     * Call `link` with this method instead of navigating to it (§3.3.4) — a row's
     * **Retry**, **Approve**, **Resend**. The frontend sends the request, shows the
     * API's message and re-fetches the table. Null (or GET) keeps the action a link.
     * A DELETE still belongs to {@see deleteAction()}, which asks first.
     */
    public ?FormMethods $method = null;

    public function __construct(?string $link = null, ?string $emitName = null, ?LucideIcons $iconName = null, ?string $label = null, ?TailwindClasses $tailwindClasses = TailwindClasses::TextPrimary, ?TailwindClasses $darkTailwindClasses = null)
    {
        $this->link = $link;
        $this->emitName = $emitName;
        $this->iconName = $iconName;
        $this->label = $label;
        $this->tailwindClasses = $tailwindClasses;
        // Derived, not required: the light colour already says what this action
        // means, and its dark counterpart is a property of the colour rather than
        // of the call site.
        $this->darkTailwindClasses = $darkTailwindClasses ?? $tailwindClasses?->dark();
    }

    public static function deleteAction($id, $name, $domain = 'admin'): array
    {
        $names = Str::plural($name);
        return (new ColumnAction(
            link: route("$domain.{$names}.destroy", [$name => $id]),
            emitName: ColumnAction::deleteButtonClickedEventName,
            iconName: LucideIcons::Trash2,
            tailwindClasses: TailwindClasses::TextDanger
        ))->toArray();

    }

    public static function editAction($id, $name, $domain = 'nuxt_admin'): array
    {
        $names = Str::plural($name);
        return (new ColumnAction(
            link: route("$domain.{$names}.edit", [$name => $id]),
            iconName: LucideIcons::Pen,
            tailwindClasses: TailwindClasses::TextPrimary
        ))->toArray();

    }
    public static function linkAction(?string $link = null,?LucideIcons $iconName = null, ?string $label = null, ?TailwindClasses $tailwindClasses = TailwindClasses::TextPrimary, ?TailwindClasses $darkTailwindClasses = null, ?FormMethods $method = null): array
    {
        return (new ColumnAction(
            link: $link,
            iconName: $iconName,
            label: $label,
            tailwindClasses: $tailwindClasses,
            darkTailwindClasses: $darkTailwindClasses
        ))->method($method)->toArray();

    }

    public static function showAction($id, $name, $color = TailwindClasses::TextPrimary, $label = '', $iconName = LucideIcons::Eye, $domain = 'nuxt_admin', ?TailwindClasses $darkColor = null): array
    {
        $names = Str::plural($name);
        return (new ColumnAction(
            link: route("$domain.{$names}.show", [$name => $id]),
            iconName: $iconName,
            label: $label,
            tailwindClasses: $color,
            darkTailwindClasses: $darkColor
        ))->toArray();

    }

    /**
     * The standard row buttons.
     *
     * `$withView` defaults to FALSE: a row reaches its detail page through its own
     * primary cell — the name/code column, rendered as a link via `->hasAction()` and a
     * labelled {@see showAction()} in the Resource (NUXT_INTEGRATION.md §3.3.2) — so a
     * separate show button is a second control to the same place.
     *
     * Pass `withView: true` for a table that has NOT linked its primary column; without
     * one of the two, the row has no route to its show page at all.
     */
    public static function generateActions($id, $name, $withDelete = true, $withEdit = true, $withView = false)
    {
        $actions = [];
        if ($withDelete)
        {
            $actions[] = self::deleteAction($id, $name);
        }
        if ($withEdit)
        {
            $actions[] = self::editAction($id, $name);
        }
        if ($withView)
        {
            $actions[] = self::showAction($id, $name);
        }
        return $actions;

    }


    /** Send `link` this method instead of navigating — see {@see $method}. */
    public function method(?FormMethods $method): self
    {
        $this->method = $method === FormMethods::Get ? null : $method;

        return $this;
    }

    /** Hover text for an icon-only action — see {@see $tooltip}. */
    public function tooltip(?string $text): self
    {
        $this->tooltip = $text;

        return $this;
    }

    public function toArray(): array
    {
        return array_filter(get_object_vars($this), fn($value) => $value !== null);
    }

}