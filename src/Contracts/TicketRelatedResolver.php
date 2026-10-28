<?php

namespace AriyaTech\DynamicUI\Contracts;

use AriyaTech\DynamicUI\Support\Tickets\TicketPortal;
use Illuminate\Database\Eloquent\Model;

/**
 * Resolves the record a ticket is ABOUT — "my order #1042 never arrived".
 *
 * The owner sends `related_type` + `related_id`; this decides whether that pair
 * names something the owner may attach. Ownership is the part that matters: an
 * id is a guess away from someone else's order, and a ticket that links it would
 * hand the other person's order details to whoever asked.
 *
 * The default {@see \AriyaTech\DynamicUI\Support\Tickets\ConfigTicketRelatedResolver}
 * reads `dynamic-ui.tickets.related`. Bind your own (before the package's
 * `bindIf`) when ownership is not one foreign key.
 */
interface TicketRelatedResolver
{
    /** @return array<string, string> type key => localized label, for the `meta` endpoint */
    public function types(): array;

    /** The record, when `$owner` may link it — null otherwise (the request is refused). */
    public function resolve(string $type, string $id, Model $owner): ?Model;

    /** The type key of a stored related record ("order"), or null if unconfigured. */
    public function typeOf(Model $related): ?string;

    /** How the record is named in the thread header ("#1042"). */
    public function label(Model $related): ?string;

    /** Where the portal links to it, or null for plain text. */
    public function url(Model $related, TicketPortal $portal): ?string;
}
