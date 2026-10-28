<?php

namespace AriyaTech\DynamicUI\Support\Tickets;

use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Ticket queries, per audience. An owner only ever reaches tickets through
 * {@see ownerQuery()}, so "not yours" and "does not exist" are the same 404 —
 * a probe for someone else's ticket id learns nothing.
 */
class TicketRepository
{
    /** What the thread view needs, in one round of eager loads. */
    public const THREAD_RELATIONS = ['ticketable', 'related', 'assignee', 'messages.sender'];

    public function ownerQuery(Model $owner): Builder
    {
        return Ticket::query()->ownedBy($owner);
    }

    /** The owner's tickets, newest activity first. `status=active` = not resolved/closed. */
    public function ownerIndex(Model $owner, array $filters): LengthAwarePaginator
    {
        $status = $filters['status'] ?? null;

        return $this->ownerQuery($owner)
            ->with(['related', 'latestPublicMessage'])
            // Counted without internal notes — the count is the owner's to see too.
            ->withCount(['messages' => fn (Builder $q) => $q->where('is_internal', false)->where('side', '!=', Ticket::SIDE_SYSTEM)])
            ->when($status === 'active', fn (Builder $q) => $q->whereNotIn('status', Ticket::CLOSED_STATUSES))
            ->when($status && $status !== 'active', fn (Builder $q) => $q->where('status', $status))
            ->orderByDesc('last_message_at')
            ->paginate((int) ($filters['per_page'] ?? config('dynamic-ui.tickets.per_page', 15)));
    }

    public function findForOwner(Model $owner, string $id): Ticket
    {
        return (Str::isUuid($id) ? $this->ownerQuery($owner)->whereKey($id)->first() : null) ?? $this->notFound();
    }

    /** The agent inbox: the §4 table filter request applied to every ticket. */
    public function agentIndex(array $filters): LengthAwarePaginator
    {
        return Ticket::prepareDBQuery(Ticket::query()->with(['ticketable', 'assignee']), $filters);
    }

    public function findForAgent(string $id): Ticket
    {
        // A non-UUID never reaches the query: Postgres rejects it on a uuid column
        // with a 500, where the answer should simply be "no such ticket".
        return (Str::isUuid($id) ? Ticket::query()->whereKey($id)->first() : null) ?? $this->notFound();
    }

    /**
     * Resolve an `assignee` input against the signed-in agent's own model:
     * "me" → the agent, null → nobody, an id → another agent of the same class.
     * Returns false for an id that matches nobody, so the endpoint can 422.
     */
    public function resolveAssignee(Model $agent, ?string $input): Model|false|null
    {
        if ($input === null || $input === '')
        {
            return null;
        }

        if ($input === 'me')
        {
            return $agent;
        }

        return $agent->newQuery()->whereKey($input)->first() ?? false;
    }

    private function notFound(): never
    {
        throw new HttpException(404, trans('dynamic-ui::tickets.api.not_found'));
    }
}
