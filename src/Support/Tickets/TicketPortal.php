<?php

namespace AriyaTech\DynamicUI\Support\Tickets;

use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * One entry of `dynamic-ui.tickets.portals` — a set of ticket endpoints for ONE
 * audience, mounted behind that audience's guard.
 *
 *   'customer' => ['role' => 'owner', 'guard' => 'customers-api', 'prefix' => 'customer/tickets'],
 *   'admin'    => ['role' => 'agent', 'guard' => 'admins-api',    'prefix' => 'admin/tickets'],
 *
 * An OWNER portal sees only the tickets its signed-in user raised, and can open,
 * reply to and close them. An AGENT portal sees every ticket, triages, assigns,
 * writes internal notes and deletes. Who the user is comes from the portal's guard,
 * never from the request, so a portal cannot be talked into acting as someone else.
 */
final class TicketPortal
{
    public const ROLE_OWNER = 'owner';
    public const ROLE_AGENT = 'agent';

    /** The request attribute {@see \AriyaTech\DynamicUI\Http\Middleware\ResolveTicketPortal} sets. */
    public const REQUEST_ATTRIBUTE = 'dynamic_ui_ticket_portal';

    private function __construct(
        public readonly string  $key,
        public readonly string  $role,
        public readonly ?string $guard,
        public readonly string  $prefix,
        public readonly string  $routeName,
        public readonly array   $middleware,
        public readonly ?string $ability,
        public readonly ?string $ticketLink,
        public readonly array   $ownerLinks,
        public readonly ?array  $categories = null,
        public readonly ?string $ownerSearch = null,
    ) {
    }

    public static function make(string $key, array $config): self
    {
        $role = $config['role'] ?? self::ROLE_OWNER;

        if (! in_array($role, [self::ROLE_OWNER, self::ROLE_AGENT], true))
        {
            throw new InvalidArgumentException("dynamic-ui.tickets.portals.{$key}.role must be 'owner' or 'agent', got '{$role}'.");
        }

        $guard = $config['guard'] ?? null;

        return new self(
            key: $key,
            role: $role,
            guard: $guard,
            prefix: trim((string) ($config['prefix'] ?? "{$key}/tickets"), '/'),
            // `as` lets a host keep route names its permission system already knows
            // (otlub gates admin routes by name: `admin.tickets.reply`).
            routeName: rtrim((string) ($config['as'] ?? "dynamic-ui.tickets.{$key}"), '.') . '.',
            // A guard implies its auth middleware; an explicit list replaces both.
            middleware: (array) ($config['middleware'] ?? array_values(array_filter(['api', $guard ? "auth:{$guard}" : 'auth']))),
            ability: $config['ability'] ?? null,
            ticketLink: $config['ticket_link'] ?? null,
            ownerLinks: (array) ($config['owner_links'] ?? []),
            // The categories this portal may PICK — e.g. a `warranty` category only
            // the app itself opens. Null → all of `tickets.categories`.
            categories: isset($config['categories']) ? array_values((array) $config['categories']) : null,
            // Agent portals: a route NAME or URL answering `?keyword=` with
            // `{data: [{value, text}]}` — makes the requester column a filter.
            ownerSearch: $config['owner_search'] ?? null,
        );
    }

    /** @return array<string, self> every configured portal, keyed by name */
    public static function all(): array
    {
        $portals = [];
        foreach ((array) config('dynamic-ui.tickets.portals', []) as $key => $config)
        {
            $portals[$key] = self::make((string) $key, (array) $config);
        }

        return $portals;
    }

    public static function find(?string $key): ?self
    {
        return $key !== null ? (self::all()[$key] ?? null) : null;
    }

    /**
     * The agent portal the inbox page and `Ticket::table()` belong to:
     * `dynamic-ui.tickets.page.portal`, else the first agent portal declared.
     */
    public static function defaultAgent(): ?self
    {
        $portals = self::all();
        $named = config('dynamic-ui.tickets.page.portal');

        if (is_string($named) && isset($portals[$named]))
        {
            return $portals[$named];
        }

        foreach ($portals as $portal)
        {
            if ($portal->isAgent())
            {
                return $portal;
            }
        }

        return null;
    }

    public static function fromRequest(Request $request): self
    {
        $portal = $request->attributes->get(self::REQUEST_ATTRIBUTE);

        if (! $portal instanceof self)
        {
            // A route mounted by hand without the middleware. Failing loudly beats
            // falling back to some portal and answering as the wrong audience.
            throw new InvalidArgumentException('No ticket portal on this request — mount the route through TicketRoutes or ResolveTicketPortal.');
        }

        return $portal;
    }

    public function isAgent(): bool
    {
        return $this->role === self::ROLE_AGENT;
    }

    public function isOwner(): bool
    {
        return $this->role === self::ROLE_OWNER;
    }

    /** The signed-in user on this portal's guard. 401 when there is none. */
    public function user(): Model
    {
        $user = auth($this->guard)->user();

        if (! $user instanceof Model)
        {
            abort(401);
        }

        return $user;
    }

    /** False when the portal has an ability and the user is denied it. */
    public function allows(): bool
    {
        if (! is_string($this->ability) || $this->ability === '')
        {
            return true;
        }

        return Gate::forUser(auth($this->guard)->user())->allows($this->ability);
    }

    public function route(string $name, mixed $parameters = []): string
    {
        return route($this->routeName . $name, $parameters);
    }

    /** The requester filter's search endpoint, resolved lazily (config cannot call route()). */
    public function ownerSearchUrl(): ?string
    {
        if (! is_string($this->ownerSearch) || $this->ownerSearch === '')
        {
            return null;
        }

        return \Illuminate\Support\Facades\Route::has($this->ownerSearch) ? route($this->ownerSearch) : $this->ownerSearch;
    }

    /** @return string[] categories selectable on this portal (a subset of the configured ones) */
    public function selectableCategories(): array
    {
        $all = TicketOptions::categories();

        return $this->categories === null ? $all : array_values(array_intersect($all, $this->categories));
    }

    /** The frontend path of a ticket on this portal, when configured. */
    public function ticketUrl(Ticket $ticket): ?string
    {
        return $this->ticketLink ? str_replace([':id', '{id}'], $ticket->getKey(), $this->ticketLink) : null;
    }

    /** Where an agent clicks through to the person who raised a ticket. */
    public function ownerUrl(Ticket $ticket): ?string
    {
        $template = $this->ownerLinks[$ticket->ownerKind()] ?? null;

        return $template ? str_replace([':id', '{id}'], (string) $ticket->ticketable_id, $template) : null;
    }
}
