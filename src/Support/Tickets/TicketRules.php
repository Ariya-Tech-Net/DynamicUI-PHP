<?php

namespace AriyaTech\DynamicUI\Support\Tickets;

use AriyaTech\DynamicUI\Contracts\TicketRelatedResolver;
use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use Illuminate\Validation\Rule;

/**
 * Validation for every ticket endpoint, kept with the vocabularies it checks
 * against. Every enum-like input is validated against the CONFIGURED list, never
 * taken as sent: the body is JSON a client can put anything into, and a stored
 * priority nobody configured renders as a badge with no colour and no label.
 */
final class TicketRules
{
    public static function open(?TicketPortal $portal = null): array
    {
        $types = array_keys(app(TicketRelatedResolver::class)->types());
        $categories = $portal ? $portal->selectableCategories() : TicketOptions::categories();

        return [
            'subject'      => ['required', 'string', 'max:' . self::maxSubject()],
            'body'         => ['required', 'string', 'max:' . self::maxBody()],
            'category'     => ['nullable', 'string', Rule::in($categories)],
            'priority'     => ['nullable', 'string', Rule::in(TicketOptions::priorities())],
            'related_type' => ['nullable', 'string', Rule::in($types), 'required_with:related_id'],
            'related_id'   => ['nullable', 'string', 'max:64', 'required_with:related_type'],
            ...self::voiceMeta(),
        ];
    }

    public static function reply(bool $agent): array
    {
        return [
            'body'     => ['required', 'string', 'max:' . self::maxBody()],
            // Accepted from agents only. An owner sending it is refused outright
            // rather than ignored, so a client bug surfaces instead of a note
            // silently becoming a public message.
            'internal' => $agent ? ['sometimes', 'boolean'] : ['prohibited'],
            ...self::voiceMeta(),
        ];
    }

    public static function update(): array
    {
        return [
            'status'   => ['sometimes', 'string', Rule::in(Ticket::STATUSES)],
            'priority' => ['sometimes', 'string', Rule::in(TicketOptions::priorities())],
            'category' => ['sometimes', 'string', Rule::in(TicketOptions::categories())],
            // "me" (the signed-in agent), null (unassign), or another agent's key —
            // looked up in the SAME model as the signed-in agent, so an id can never
            // assign the ticket to a customer.
            'assignee' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }

    /** The owner's rating of a resolved ticket (`tickets.csat`). */
    public static function rate(): array
    {
        return [
            'rating'  => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** One table cell: `{id, column, value}`. Only triage columns are editable. */
    public const INLINE_COLUMNS = ['status', 'priority'];

    public static function inline(): array
    {
        return [
            'id'     => ['required', 'string', 'max:64'],
            'column' => ['required', 'string', Rule::in(self::INLINE_COLUMNS)],
            'value'  => ['required', 'string'],
        ];
    }

    /** @return string[] the legal values for one inline column */
    public static function inlineValues(string $column): array
    {
        return match ($column) {
            'status'   => Ticket::STATUSES,
            'priority' => TicketOptions::priorities(),
            default    => [],
        };
    }

    public static function ownerIndex(): array
    {
        return [
            'status'   => ['nullable', 'string', Rule::in([...Ticket::STATUSES, 'active'])],
            'page'     => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * How a message was written — `{voice: {language, engine}}` — kept on the
     * message for support's benefit ("dictated in Kurdish, may contain errors").
     */
    private static function voiceMeta(): array
    {
        return [
            'voice'          => ['nullable', 'array'],
            'voice.language' => ['nullable', 'string', 'max:16'],
            'voice.engine'   => ['nullable', 'string', Rule::in(['browser', 'server'])],
        ];
    }

    public static function maxSubject(): int
    {
        return max(1, (int) config('dynamic-ui.tickets.max_subject', 150));
    }

    public static function maxBody(): int
    {
        return max(1, (int) config('dynamic-ui.tickets.max_body', 5000));
    }
}
