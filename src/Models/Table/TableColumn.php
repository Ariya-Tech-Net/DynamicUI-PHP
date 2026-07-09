<?php

namespace AriyaTech\DynamicUI\Models\Table;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\BadgeColor;
use AriyaTech\DynamicUI\enums\DynamicInputTypes;
use AriyaTech\DynamicUI\Models\SearchableModel;
use Illuminate\Contracts\Support\Arrayable;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TableColumn implements Arrayable
{
    use SerializesToJson;

    public bool $searchable = false;

    public bool $sortable = false;

    public bool $show_in_table = false;

    public bool $has_action = false;

    public ?string $search_key = null;

    public DynamicInputTypes $type = DynamicInputTypes::String;

    public ?string $display_name = null;

    public ?string $display_key = null;

    public DynamicInputTypes $display_type = DynamicInputTypes::String;

    public array $allowedSearchMethods = [];

    public ?AllowedValuesSelectInput $allowed_values = null;

    /** Default badge color pair: ['background_color' => ..., 'text_color' => ...]. */
    public ?array $badge = null;

    /** Per-value badge color pairs (e.g. status value => color pair). */
    public ?array $badge_colors = null;

    private ?string $linkAddress;

    private ?string $image_key;

    public function __construct(
        ?string                   $search_key = null,
        ?string                   $display_name = null,
        DynamicInputTypes         $type = DynamicInputTypes::String,
        bool                      $searchable = true,
        bool                      $sortable = true,
        bool                      $display_in_table = true,
        DynamicInputTypes         $display_type = null,
        string                    $display_key = null,
        array                     $allowedSearchMethods = [],
        ?AllowedValuesSelectInput $allowed_values = null,
        ?string                   $linkAddress = null,
        bool                      $has_action = false,
        string                    $image_key = null,
    ) {
        $this->search_key = $search_key;
        $this->display_name = $display_name ?? $search_key;
        $this->display_type = $display_type ?? $type;
        $this->display_key = $display_key ?? $search_key;

        $this->type = $type;

        $this->searchable = $searchable;
        $this->sortable = $sortable;
        $this->show_in_table = $display_in_table;

        if ($this->type == DynamicInputTypes::Select && !$allowed_values)
        {
            throw new HttpException(500, 'provide allowed values for select fields ');
        }

        $this->allowedSearchMethods = $allowedSearchMethods ?: $this->setAllowedSearchMethods($allowedSearchMethods);
        $this->allowed_values = $allowed_values;
        $this->linkAddress = $linkAddress;
        $this->has_action = $has_action;
        $this->image_key = $image_key;

        if ($this->has_action)
        {
            $this->searchable = $searchable ?? false;
            $this->sortable = $searchable ?? false;
            $this->show_in_table = true;
            $this->display_name = $display_name ?? 'Actions';
            $this->display_key = $display_key ?? 'Actions';
        }
    }

    public function toArray() : array
    {
        return array_filter(get_object_vars($this), fn ($value) => $value !== null);
    }

    private function setAllowedSearchMethods(array $allowedSearchMethods) : array
    {
        if (in_array($this->type, [DynamicInputTypes::Boolean, DynamicInputTypes::Select]) && !$allowedSearchMethods)
        {
            return [SearchableModel::ALLOWED_SEARCHES[SearchableModel::EQUAL]];
        }
        elseif (in_array($this->type, [DynamicInputTypes::String, DynamicInputTypes::TextAria]) && !$allowedSearchMethods)
        {
            return [
                SearchableModel::ALLOWED_SEARCHES[SearchableModel::EQUAL],
                SearchableModel::ALLOWED_SEARCHES[SearchableModel::CONTAINS],
                SearchableModel::ALLOWED_SEARCHES[SearchableModel::STARTS_WITH],
                SearchableModel::ALLOWED_SEARCHES[SearchableModel::ENDS_WITH],
            ];
        }
        elseif (in_array($this->type, [DynamicInputTypes::Number, DynamicInputTypes::Date]) && !$allowedSearchMethods)
        {
            return [
                SearchableModel::ALLOWED_SEARCHES[SearchableModel::EQUAL],
                SearchableModel::ALLOWED_SEARCHES[SearchableModel::HigherOrEqualThan],
                SearchableModel::ALLOWED_SEARCHES[SearchableModel::LowerOrEqualThan],
            ];
        }

        return [SearchableModel::ALLOWED_SEARCHES[SearchableModel::EQUAL]];
    }

    // ---------------------------------------------------------------------
    // Factory helpers — terse, intent-revealing column builders.
    // ---------------------------------------------------------------------

    public static function text(string $search_key, ?string $display_name = null) : self
    {
        return new self(search_key: $search_key, display_name: $display_name, type: DynamicInputTypes::String);
    }

    public static function number(string $search_key, ?string $display_name = null) : self
    {
        return new self(search_key: $search_key, display_name: $display_name, type: DynamicInputTypes::Number);
    }

    public static function boolean(string $search_key, ?string $display_name = null) : self
    {
        return new self(search_key: $search_key, display_name: $display_name, type: DynamicInputTypes::Boolean);
    }

    public static function date(string $search_key, ?string $display_name = null) : self
    {
        return new self(search_key: $search_key, display_name: $display_name, type: DynamicInputTypes::Date);
    }

    public static function select(string $search_key, AllowedValuesSelectInput $allowedValues, ?string $display_name = null) : self
    {
        return new self(
            search_key: $search_key,
            display_name: $display_name,
            type: DynamicInputTypes::Select,
            allowed_values: $allowedValues,
        );
    }

    /**
     * A pill/badge column. Carries a default color pair (background + text);
     * use {@see badgeColors()} to map individual cell values to their own pair.
     */
    public static function badge(string $search_key, ?string $display_name = null, BadgeColor $color = BadgeColor::Gray) : self
    {
        $column = new self(search_key: $search_key, display_name: $display_name, type: DynamicInputTypes::Badge);
        $column->badge = $color->toArray();

        return $column;
    }

    /** The trailing row-actions column (edit / show / delete buttons). */
    public static function actions(?string $display_key = 'actions', ?string $display_name = null) : self
    {
        return new self(display_name: $display_name, has_action: true, display_key: $display_key, sortable: false, searchable: false);
    }

    // ---------------------------------------------------------------------
    // Fluent tweaks — only touch presentation flags, never re-derive search.
    // ---------------------------------------------------------------------

    public function displayName(string $display_name) : self
    {
        $this->display_name = $display_name;

        return $this;
    }

    public function displayKey(string $display_key) : self
    {
        $this->display_key = $display_key;

        return $this;
    }
    public function setSearchKey(string $search_key) : self
    {
        $this->search_key = $search_key;

        return $this;
    }

    public function displayType(DynamicInputTypes $display_type) : self
    {
        $this->display_type = $display_type;

        return $this;
    }

    public function link(string $address) : self
    {
        $this->linkAddress = $address;

        return $this;
    }

    public function image(string $image_key) : self
    {
        $this->image_key = $image_key;

        return $this;
    }

    /**
     * Map specific cell values to badge color pairs (e.g. a status column where
     * 'active' is green and 'banned' is red). Values not in the map fall back to
     * the column's default badge color.
     *
     * This also switches the cell renderer to a badge (`display_type = badge`)
     * while leaving `type` untouched — so you can chain it onto a
     * {@see select()} column to keep its filter dropdown and still render pills.
     *
     * @param array<string, BadgeColor> $map  value => BadgeColor
     */
    public function badgeColors(array $map) : self
    {
        $this->display_type = DynamicInputTypes::Badge;
        $this->badge_colors = array_map(static fn (BadgeColor $color) => $color->toArray(), $map);

        return $this;
    }

    public function notSearchable() : self
    {
        $this->searchable = false;

        return $this;
    }

    public function notSortable() : self
    {
        $this->sortable = false;

        return $this;
    }

    public function hideFromTable() : self
    {
        $this->show_in_table = false;

        return $this;
    }

    public function hasAction(bool $hasAction = true) : self
    {
        $this->has_action = $hasAction;

        return $this;
    }

    public function searchMethods(array $methods) : self
    {
        $this->allowedSearchMethods = $methods;

        return $this;
    }
}
