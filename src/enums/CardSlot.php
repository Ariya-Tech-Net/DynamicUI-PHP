<?php

namespace AriyaTech\DynamicUI\enums;

/**
 * Where a column lands when the SAME table is rendered as CARDS instead of rows.
 *
 * A cards view is not a second schema — it is the table's columns re-slotted. That
 * is why filters, sorting, pagination, export and row actions keep working with no
 * extra endpoint, and why a page can toggle table ⇄ cards without a backend change.
 *
 * A column that declares no slot still appears on the card as a labelled `Body`
 * field, so an existing table renders as cards with zero edits — declaring slots
 * just makes it look deliberate.
 */
enum CardSlot: string {
    /** The card heading. If the column has a `link()`, the whole card is clickable. */
    case Title = 'title';
    /** A muted second line under the title. */
    case Subtitle = 'subtitle';
    /** The card's hero image. Reads the column's `image()` key, else its value. */
    case Image = 'image';
    /** A pill in the top corner. */
    case Badge = 'badge';
    /** A labelled field in the card body (the default for un-slotted columns). */
    case Body = 'body';
    /** A muted line in the card footer, beside the actions. */
    case Footer = 'footer';
    /** Shown in the table, but never on a card. */
    case Hidden = 'hidden';
}
