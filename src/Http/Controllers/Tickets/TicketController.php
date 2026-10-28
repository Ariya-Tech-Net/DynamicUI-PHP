<?php

namespace AriyaTech\DynamicUI\Http\Controllers\Tickets;

use AriyaTech\DynamicUI\Contracts\TicketRelatedResolver;
use AriyaTech\DynamicUI\Http\Resources\Tickets\TicketResource;
use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use AriyaTech\DynamicUI\Support\Tickets\TicketOptions;
use AriyaTech\DynamicUI\Support\Tickets\TicketPortal;
use AriyaTech\DynamicUI\Support\Tickets\TicketRepository;
use AriyaTech\DynamicUI\Support\Tickets\TicketRules;
use AriyaTech\DynamicUI\Support\Tickets\TicketService;
use AriyaTech\DynamicUI\Support\Voice\VoiceConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What both sides of a ticket share: the `meta` vocabulary, reading a thread and
 * replying to it. {@see OwnerTicketController} and {@see AgentTicketController}
 * differ only in which tickets they can reach and what else they may do.
 */
abstract class TicketController
{
    public function __construct(
        protected readonly TicketRepository $tickets,
        protected readonly TicketService    $service,
    ) {
    }

    /** The ticket this portal's user may see, or a 404. */
    abstract protected function find(Request $request, string $id): Ticket;

    /** GET {prefix}/meta — everything a frontend needs to draw this portal's screens. */
    public function meta(Request $request): JsonResponse
    {
        $portal = TicketPortal::fromRequest($request);

        return response()->json(['meta' => [
            'portal'     => ['key' => $portal->key, 'role' => $portal->role],
            'statuses'   => TicketOptions::describe(TicketOptions::KIND_STATUS),
            'priorities' => TicketOptions::describe(TicketOptions::KIND_PRIORITY),
            // What THIS portal may pick (agents see every category).
            'categories' => array_values(array_filter(
                TicketOptions::describe(TicketOptions::KIND_CATEGORY),
                fn (array $option) => $portal->isAgent() || in_array($option['value'], $portal->selectableCategories(), true),
            )),
            'defaults'   => [
                'priority' => TicketOptions::defaultPriority(),
                'category' => TicketOptions::defaultCategory(),
            ],
            'limits'     => ['subject' => TicketRules::maxSubject(), 'body' => TicketRules::maxBody()],
            'related'    => collect(app(TicketRelatedResolver::class)->types())
                ->map(fn ($label, $type) => ['type' => $type, 'label' => $label])
                ->values(),
            'voice'      => VoiceConfig::forFrontend($portal->route('transcribe')),
        ]]);
    }

    /** GET {prefix}/{ticket} — the ticket with its whole timeline. */
    public function show(Request $request, string $ticket): JsonResponse
    {
        return $this->ticketResponse($request, $this->find($request, $ticket));
    }

    /** POST {prefix}/{ticket}/reply */
    public function reply(Request $request, string $ticket): JsonResponse
    {
        $portal = TicketPortal::fromRequest($request);
        $model = $this->find($request, $ticket);
        $data = $request->validate(TicketRules::reply($portal->isAgent()));

        $this->service->reply(
            $model,
            $portal->user(),
            $portal->isAgent() ? Ticket::SIDE_AGENT : Ticket::SIDE_OWNER,
            $data['body'],
            (bool) ($data['internal'] ?? false),
            isset($data['voice']) ? ['voice' => $data['voice']] : null,
        );

        return $this->ticketResponse($request, $model->fresh(), trans('dynamic-ui::tickets.api.reply_sent'));
    }

    protected function ticketResponse(Request $request, Ticket $ticket, ?string $message = null, int $status = 200): JsonResponse
    {
        $portal = TicketPortal::fromRequest($request);
        $ticket->loadMissing(TicketRepository::THREAD_RELATIONS);

        return response()->json(array_filter([
            'message' => $message,
            'ticket'  => TicketResource::for($ticket, $portal, $portal->user())->toArray($request),
        ], fn ($value) => $value !== null), $status);
    }
}
