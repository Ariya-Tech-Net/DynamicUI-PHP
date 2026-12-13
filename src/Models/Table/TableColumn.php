<?php

namespace AriyaTech\DynamicUI\Models\Table;

use AriyaTech\DynamicUI\Concerns\SerializesToJson;
use AriyaTech\DynamicUI\enums\BadgeColor;
use AriyaTech\DynamicUI\enums\CardSlot;
use AriyaTech\DynamicUI\enums\DynamicInputTypes;
use AriyaTech\DynamicUI\enums\OnlineStatus;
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

    /**
     * Cards view only: which slot of the card this column renders into. Null ⇒ the
     * frontend drops it into the card body as a labelled field, so a table needs no
     * card metadata at all to render as cards. {@see CardSlot}
     */
    public ?CardSlot $card_slot = null;

    /**
     * The most characters a text or link cell shows before "…" (the full text is the
     * cell's tooltip, and the record's show page shows it whole). Null ⇒ the
     * frontend's default (50); 0 ⇒ never cut. {@see maxChars()}
     */
    public ?int $max_chars = null;

    /** Star count when display_type is Rating. */
    public ?int $max = null;

    /** Row key holding the presence shown beside the value ({@see onlineStatus()}). */
    public ?string $status_key = null;

    /** status => label for that presence dot's tooltip. */
    public ?array $status_labels = null;

    /** This cell can be edited in place (needs DynamicTable::editableUrl()). */
    public ?bool $editable = null;

    private ?string $linkAddress;

    private ?string $image_key;

    /**
     * The `image_key` thumbnail beside the value is itself an upload target
     * ({@see image()} with `editable: true`). Separate from `editable`, which is the
     * VALUE's editor: a name column can take a new avatar without its name becoming
     * a text box.
     */
    public ?bool $image_editable = null;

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

    /** A colour-swatch cell — renders the hex value as a filled circle/chip. */
    public static function color(string $search_key, ?string $display_name = null) : self
    {
        return new self(search_key: $search_key, display_name: $display_name, type: DynamicInputTypes::Color, searchable: false, sortable: false);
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

    /**
     * A star-rating cell — `$max` stars, filled to the row's value. 3 of 5 renders as
     * three gold stars and two gray. Read-only; the value still filters/sorts as a
     * number, so `type` stays Number and only the RENDERER changes.
     */
    public static function rating(string $search_key, ?string $display_name = null, int $max = 5) : self
    {
        $column = new self(search_key: $search_key, display_name: $display_name, type: DynamicInputTypes::Number);
        $column->display_type = DynamicInputTypes::Rating;
        $column->max = $max;

        return $column;
    }

    /**
     * A switch cell — the same boolean a `boolean` column shows as a Yes/No pill, but
     * flippable in place.
     *
     * Give it a `->link()` and the cell POSTs `{ value: <new> }` there itself (the
     * `:id` token is substituted from the row), so the toggle persists with no host
     * wiring — the same deal the delete action gets. Without a link it emits
     * `toggleChanged` and the host saves it.
     *
     * `type` stays Boolean, so the column keeps its Yes/No filter dropdown.
     */
    public static function toggle(string $search_key, ?string $display_name = null, ?string $link = null) : self
    {
        $column = new self(search_key: $search_key, display_name: $display_name, type: DynamicInputTypes::Boolean);
        $column->display_type = DynamicInputTypes::Toggle;

        if ($link)
        {
            $column->link($link);
        }

        return $column;
    }

    /**
     * A PICTURE cell — the column renders as a thumbnail instead of text. Click it to
     * view it full size; chain {@see editable()} and clicking uploads a replacement in
     * place, to the table's {@see DynamicTable::editableUrl()} (§3.6).
     *
     *   TableColumn::imageCell('avatar', trans('users::table.photo'))
     *       ->editable()
     *       ->notSearchable()
     *       ->notSortable()
     *
     * NOT the same thing as {@see image()}, and the difference has bitten people:
     * `->image('photo_url')` hangs a small avatar BESIDE a text cell's value (a name
     * column with a face next to it), and leaves the cell itself text — so adding
     * `->editable()` to one of those makes the NAME editable, not the picture. For an
     * editable avatar beside the name use `->image('photo_url', editable: true)`;
     * this is the one that makes the cell ITSELF the image. Pass `$image_key` when the URL lives under a different row key than the
     * column's own.
     *
     * `type` stays String, so the column keeps an ordinary filter control and sorts
     * like any other string; a URL is rarely worth either, hence the `->notSearchable()`
     * in the example.
     */
    public static function imageCell(string $search_key, ?string $display_name = null, ?string $image_key = null) : self
    {
        $column = new self(
            search_key: $search_key,
            display_name: $display_name,
            type: DynamicInputTypes::String,
            image_key: $image_key,
        );
        $column->display_type = DynamicInputTypes::Image;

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

    /**
     * Hang a small thumbnail BESIDE this cell's value, read from `$image_key` on the
     * row — a name column with the person's face next to it.
     *
     * The cell stays what it was. Pass `editable: true` and clicking the thumbnail
     * uploads a replacement to the table's {@see DynamicTable::editableUrl()}, posted
     * as `{ id, column: $image_key, value: <file> }` — the same request an editable
     * {@see imageCell()} makes, so one endpoint serves both. That is the way to let a
     * user change an avatar WITHOUT a second column holding the same picture:
     *
     *   TableColumn::text('name', trans('admin::table.name'))
     *       ->image('profile_url', editable: true)
     *
     * The name itself stays read-only unless the column is also `->editable()`.
     */
    public function image(string $image_key, bool $editable = false) : self
    {
        $this->image_key = $image_key;
        $this->image_editable = $editable ?: null; // null ⇒ stripped from the payload

        return $this;
    }

    /**
     * Hang a presence dot BESIDE this cell's value, read from `$status_key` on the row
     * — on the corner of the {@see image()} avatar when the column has one, else just
     * before the value. Green (online), yellow (away) and red (busy) ping; gray
     * (offline) stays still. Like `image()` it decorates the column it is called on,
     * so the dot sits next to the name rather than in a column of its own:
     *
     *   TableColumn::text('name', trans('admin::table.name'))
     *       ->image('profile_url')
     *       ->onlineStatus('online_status')
     *
     * The row value is an {@see OnlineStatus} value or a plain boolean (true ⇒ online),
     * so an existing `is_online` flag works as-is; from a timestamp, send
     * `OnlineStatus::fromLastSeen($row->last_seen_at)->value`. Labels (the dot's
     * tooltip) follow the request's locale; `$labels` overrides some of them.
     *
     * @param array<string, string> $labels status => label, merged over the defaults
     */
    public function onlineStatus(string $status_key, array $labels = []) : self
    {
        $this->status_key = $status_key;
        $this->status_labels = array_merge(OnlineStatus::labels(), $labels);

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

    // ---------------------------------------------------------------------
    // Cards view — where this column lands when the SAME table is rendered as
    // cards (DynamicTable::enableCards()). Purely presentational: none of these
    // touch `type`, `searchable` or `sortable`, so the column keeps its filter
    // dropdown and its sort button in the table view.
    // ---------------------------------------------------------------------

    public function cardSlot(?CardSlot $slot) : self
    {
        $this->card_slot = $slot;

        return $this;
    }

    /** The card heading. Chain ->link() and the whole card becomes clickable. */
    public function cardTitle() : self
    {
        return $this->cardSlot(CardSlot::Title);
    }

    /** A muted second line under the title. */
    public function cardSubtitle() : self
    {
        return $this->cardSlot(CardSlot::Subtitle);
    }

    /**
     * The card's hero image. Reads the column's image() key when set, else its own
     * value — so ->image('thumb_url')->cardImage() and a bare url column both work.
     */
    public function cardImage() : self
    {
        return $this->cardSlot(CardSlot::Image);
    }

    /** A pill in the card's top corner. Pair with badge()/badgeColors(). */
    public function cardBadge() : self
    {
        return $this->cardSlot(CardSlot::Badge);
    }

    /** A labelled field in the card body — the default for un-slotted columns. */
    public function cardBody() : self
    {
        return $this->cardSlot(CardSlot::Body);
    }

    /** A muted line in the card footer, beside the actions. */
    public function cardFooter() : self
    {
        return $this->cardSlot(CardSlot::Footer);
    }

    /** Keep the column in the table, but never show it on a card. */
    public function hideFromCard() : self
    {
        return $this->cardSlot(CardSlot::Hidden);
    }

    /**
     * Let this cell be edited in place. Requires {@see DynamicTable::editableUrl()},
     * which is where the committed value is POSTed.
     *
     * The editor is derived from this column's `type` — the same field that already
     * tells the filter modal which control to build — so a `select` column edits
     * through a dropdown of its own `allowed_values`, a `date` through a date picker,
     * a `number` through a number input. No extra metadata needed.
     */
    public function editable(bool $editable = true) : self
    {
        $this->editable = $editable ?: null; // null ⇒ stripped from the payload

        return $this;
    }

    /**
     * Cut a long value to `$chars` characters in the table and on cards, with "…".
     * 0 never cuts. Without it the frontend cuts at 50 — long product names otherwise
     * stretch a column until the rest of the row scrolls out of sight.
     */
    public function maxChars(int $chars) : self
    {
        $this->max_chars = max(0, $chars);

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
