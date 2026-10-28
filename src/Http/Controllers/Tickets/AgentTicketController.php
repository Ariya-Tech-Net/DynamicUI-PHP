<?php

namespace AriyaTech\DynamicUI\Http\Controllers\Tickets;

use AriyaTech\DynamicUI\Http\Resources\Tickets\TicketIndexResource;
use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use AriyaTech\DynamicUI\Schemas\Tickets\TicketTable;
use AriyaTech\DynamicUI\Support\Tickets\TicketPortal;
use AriyaTech\DynamicUI\Support\Tickets\TicketRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * An agent portal — support staff, every ticket: the inbox table, triage,
 * assignment, internal notes and deletion.
 */
class AgentTicketController extends TicketController
{
    protected function find(Request $request, string $id): Ticket
    {
        return $this->tickets->findForAgent($id);
    }

    /** GET {prefix}/table-data — the inbox columns (§3). */
    public function tableData(Request $request): JsonResponse
    {
        return response()->json(['table_data' => TicketTable::build(TicketPortal::fromRequest($request))]);
    }

    /** GET {prefix} — the inbox rows, answering the §4 filter request. */
    public function index(Request $request): JsonResponse
    {
        $page = $this->tickets->agentIndex($request->validate(Ticket::getFilterRequestRules()));

        // The flat paginator shape (`{data, current_page, last_page, total}`), same
        // as the owner index — not a resource collection's `{data, links, meta}`.
        $page->setCollection($page->getCollection()->map(
            fn (Ticket $ticket) => (new TicketIndexResource($ticket))->toArray($request),
        ));

        return response()->json(['tickets' => $page]);
    }

    /** POST {prefix}/inline — `{id, column, value}` from an edited table cell. */
    public function inline(Request $request): JsonResponse
    {
        $portal = TicketPortal::fromRequest($request);
        $data = $request->validate(TicketRules::inline());

        // The value is checked against the column actually named: a priority is not
        // a legal status, and both arrive in the same `value` field.
        if (! in_array($data['value'], TicketRules::inlineValues($data['column']), true))
        {
            throw ValidationException::withMessages(['value' => trans('validation.in', ['attribute' => $data['column']])]);
        }

        $ticket = $this->find($request, $data['id']);
        $this->service->update($ticket, [$data['column'] => $data['value']], $portal->user());

        return response()->json(['message' => trans('dynamic-ui::tickets.api.updated'), 'id' => $ticket->id]);
    }

    /** POST {prefix}/{ticket}/update — any of status / priority / category / assignee. */
    public function update(Request $request, string $ticket): JsonResponse
    {
        $portal = TicketPortal::fromRequest($request);
        $model = $this->find($request, $ticket);
        $data = $request->validate(TicketRules::update());

        $changes = array_intersect_key($data, array_flip(['status', 'priority', 'category']));

        if (array_key_exists('assignee', $data))
        {
            $assignee = $this->tickets->resolveAssignee($portal->user(), $data['assignee']);

            if ($assignee === false)
            {
                throw ValidationException::withMessages(['assignee' => trans('dynamic-ui::tickets.api.assignee_not_found')]);
            }

            $changes['assignee'] = $assignee;
        }

        $this->service->update($model, $changes, $portal->user());

        return $this->ticketResponse($request, $model->fresh(), trans('dynamic-ui::tickets.api.updated'));
    }

    /** DELETE {prefix}/{ticket} */
    public function destroy(Request $request, string $ticket): JsonResponse
    {
        $model = $this->find($request, $ticket);
        $this->service->delete($model);

        return response()->json(['message' => trans('dynamic-ui::tickets.api.deleted'), 'id' => $ticket]);
    }
}
