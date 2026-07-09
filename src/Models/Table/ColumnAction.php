<?php

namespace AriyaTech\DynamicUI\Models\Table;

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

    public function __construct(?string $link = null, ?string $emitName = null, ?LucideIcons $iconName = null, ?string $label = null, ?TailwindClasses $tailwindClasses = TailwindClasses::TextPrimary)
    {
        $this->link = $link;
        $this->emitName = $emitName;
        $this->iconName = $iconName;
        $this->label = $label;
        $this->tailwindClasses = $tailwindClasses;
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
    public static function linkAction(?string $link = null,?LucideIcons $iconName = null, ?string $label = null, ?TailwindClasses $tailwindClasses = TailwindClasses::TextPrimary): array
    {
        return (new ColumnAction(
            link: $link,
            iconName: $iconName,
            label: $label,
            tailwindClasses: $tailwindClasses
        ))->toArray();

    }

    public static function showAction($id, $name, $color = TailwindClasses::TextPrimary, $label = '', $iconName = LucideIcons::Eye, $domain = 'nuxt_admin'): array
    {
        $names = Str::plural($name);
        return (new ColumnAction(
            link: route("$domain.{$names}.show", [$name => $id]),
            iconName: $iconName,
            label: $label,
            tailwindClasses: $color
        ))->toArray();

    }

    public static function generateActions($id, $name, $withDelete = true, $withEdit = true, $withView = true)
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


    public function toArray(): array
    {
        return array_filter(get_object_vars($this), fn($value) => $value !== null);
    }

}