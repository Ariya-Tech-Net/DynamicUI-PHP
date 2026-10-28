<?php

namespace AriyaTech\DynamicUI\Http\Controllers\Tickets;

use AriyaTech\DynamicUI\Contracts\TicketRelatedResolver;
use AriyaTech\DynamicUI\Http\Resources\Tickets\TicketIndexResource;
use AriyaTech\DynamicUI\Http\Resources\Tickets\TicketResource;
use AriyaTech\DynamicUI\Models\Table\TableFilter;
use AriyaTech\DynamicUI\Schemas\Tickets\TicketTable;
use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use AriyaTech\DynamicUI\Support\Tickets\TicketPortal;
use AriyaTech\DynamicUI\Support\Tickets\TicketRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * An owner portal — the signed-in customer / driver / user and THEIR tickets only.
 */
class OwnerTicketController extends TicketController
{
    protected function find(Request $request, string $id): Ticket
    {
        return $this->tickets->findForOwner(TicketPortal::fromRequest($request)->user(), $id);
    }

    /**
     * GET {prefix} — my tickets, newest activity first. `?status=active|open|…`
     *
     * Also answers the §4 table filter request (`filters` / `sort_column`), with
     * table rows, for a host that shows an owner's tickets as a dynamic table
     * (`Ticket::table('customer')`) rather than `<TicketList>`.
     */
    public function index(Request $request): JsonResponse
    {
        $portal = TicketPortal::fromRequest($request);
        $owner = $portal->user();

        if ($request->has('filters') || $request->has('sort_column'))
        {
            return $this->tableIndex($request, $portal, $owner);
        }

        $page = $this->tickets->ownerIndex($owner, $request->validate(TicketRules::ownerIndex()));

        $page->setCollection($page->getCollection()->map(
            fn (Ticket $ticket) => TicketResource::for($ticket, $portal, $owner)->toArray($request),
        ));

        return response()->json(['tickets' => $page]);
    }

    private function tableIndex(Request $request, TicketPortal $portal, \Illuminate\Database\Eloquent\Model $owner): JsonResponse
    {
        $filter = TableFilter::for(TicketTable::build($portal));

        $raw = $request->input('filters');
        if (is_string($raw))
        {
            $request->merge(['filters' => json_decode($raw, true) ?: []]);
        }

        $page = $filter->apply($this->tickets->ownerQuery($owner), $request->validate($filter->validationRules((array) $request->input('filters', []))));

        $page->setCollection($page->getCollection()->map(
            fn (Ticket $ticket) => (new TicketIndexResource($ticket))->toArray($request),
        ));

        return response()->json(['tickets' => $page]);
    }

    /** POST {prefix} — open a ticket with its first message. */
    public function store(Request $request): JsonResponse
    {
        $portal = TicketPortal::fromRequest($request);
        $owner = $portal->user();
        $alias = $this->applyRelatedAliases($request);

        try
        {
            $data = $request->validate(TicketRules::open($portal));
        }
        catch (ValidationException $e)
        {
            throw $this->onAlias($e, $alias);
        }

        $related = null;
        if (! empty($data['related_type']))
        {
            $related = app(TicketRelatedResolver::class)->resolve($data['related_type'], $data['related_id'], $owner);

            // "Not found" and "not yours" are one message, so the error does not
            // confirm that someone else's record exists.
            if (! $related)
            {
                throw $this->onAlias(ValidationException::withMessages(['related_id' => trans('dynamic-ui::tickets.api.related_not_found')]), $alias);
            }
        }

        $ticket = $this->service->open($owner, [
            ...$data,
            'meta' => isset($data['voice']) ? ['voice' => $data['voice']] : null,
        ], $portal, $related);

        $response = $this->ticketResponse($request, $ticket, trans('dynamic-ui::tickets.api.created'), 201);

        // Into the thread just opened (§2.15) — what a server-built create form's
        // schema cannot name before the save.
        if ($url = $portal->ticketUrl($ticket))
        {
            $response->setData([...$response->getData(true), 'redirect_to' => $url]);
        }

        return $response;
    }

    /**
     * POST {prefix}/{ticket}/rating — `{rating: 1–5, comment?}`, once the ticket is
     * resolved or closed (`tickets.csat`). A later rating replaces the earlier one.
     */
    public function rate(Request $request, string $ticket): JsonResponse
    {
        if (! config('dynamic-ui.tickets.csat.enabled', false))
        {
            abort(404);
        }

        $model = $this->find($request, $ticket);

        if (! $model->isClosed())
        {
            throw ValidationException::withMessages(['rating' => trans('dynamic-ui::tickets.api.rate_only_resolved')]);
        }

        $data = $request->validate(TicketRules::rate());
        $this->service->rate($model, (int) $data['rating'], $data['comment'] ?? null);

        return $this->ticketResponse($request, $model->fresh(), trans('dynamic-ui::tickets.api.rated'));
    }

    /**
     * `dynamic-ui.tickets.related_aliases` — a legacy field naming the related
     * record (`order_id` → type `order`), for clients built before `related_type` /
     * `related_id` existed. Rewritten onto the generic pair BEFORE validation, so it
     * goes through exactly the same ownership check; an explicit `related_type` wins.
     */
    private function applyRelatedAliases(Request $request): ?string
    {
        if ($request->filled('related_type'))
        {
            return null;
        }

        foreach ((array) config('dynamic-ui.tickets.related_aliases', []) as $field => $type)
        {
            if (is_string($field) && is_string($type) && $request->filled($field) && is_scalar($request->input($field)))
            {
                $request->merge(['related_type' => $type, 'related_id' => (string) $request->input($field)]);

                return $field;
            }
        }

        return null;
    }

    /**
     * An error about the related record, reported under the field the client
     * actually SENT. A form whose select is `purchase_request_id` shows errors
     * under that key; one filed under `related_id` would never appear.
     */
    private function onAlias(ValidationException $e, ?string $alias): ValidationException
    {
        $errors = $e->errors();

        if (! $alias || ! array_intersect(['related_id', 'related_type'], array_keys($errors)))
        {
            return $e;
        }

        $errors[$alias] = array_merge($errors['related_id'] ?? [], $errors['related_type'] ?? []);
        unset($errors['related_id'], $errors['related_type']);

        return ValidationException::withMessages($errors);
    }

    /** POST {prefix}/{ticket}/close — "this is sorted". Replying reopens it. */
    public function close(Request $request, string $ticket): JsonResponse
    {
        $portal = TicketPortal::fromRequest($request);
        $model = $this->find($request, $ticket);

        $this->service->close($model, $portal->user());

        return $this->ticketResponse($request, $model->fresh(), trans('dynamic-ui::tickets.api.closed'));
    }
}
