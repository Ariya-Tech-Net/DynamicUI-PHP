<?php

namespace AriyaTech\DynamicUI\Models\Ticket;

use AriyaTech\DynamicUI\Http\Resources\Tickets\TicketIndexResource;
use AriyaTech\DynamicUI\Models\SearchableModel;
use AriyaTech\DynamicUI\Models\Table\DynamicTable;
use AriyaTech\DynamicUI\Schemas\Tickets\TicketTable;
use AriyaTech\DynamicUI\Support\Tickets\TicketOptions;
use AriyaTech\DynamicUI\Support\Tickets\TicketParticipant;
use AriyaTech\DynamicUI\Support\Tickets\TicketPortal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A support ticket (`dynamic-ui.tickets`).
 *
 * Raised by an OWNER — any model: a customer, a driver, a vendor, a `User` — and
 * answered by an AGENT, which is whatever model the host's agent portal
 * authenticates. Both are polymorphic, as are the record the ticket is about
 * (`related`) and the author of every {@see TicketMessage}, so one table serves
 * every portal a host runs.
 *
 * The workflow (statuses) is fixed here because {@see \AriyaTech\DynamicUI\Support\Tickets\TicketService}
 * moves tickets through it; categories and priorities are configuration.
 */
class Ticket extends SearchableModel
{
    use HasUuids;

    protected $table = 'dynamic_ui_tickets';

    // ---- Status workflow ----------------------------------------------------
    public const STATUS_OPEN        = 'open';         // raised, awaiting support
    public const STATUS_IN_PROGRESS = 'in_progress';  // support is handling it
    public const STATUS_RESOLVED    = 'resolved';     // support marked it solved
    public const STATUS_CLOSED      = 'closed';       // closed by the owner or support

    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_IN_PROGRESS,
        self::STATUS_RESOLVED,
        self::STATUS_CLOSED,
    ];

    // ---- Default priorities (configurable — these are the shipped values) ---
    public const PRIORITY_LOW    = 'low';
    public const PRIORITY_NORMAL = 'normal';
    public const PRIORITY_HIGH   = 'high';
    public const PRIORITY_URGENT = 'urgent';

    /** No longer actively awaiting support — an owner reply reopens these. */
    public const CLOSED_STATUSES = [self::STATUS_RESOLVED, self::STATUS_CLOSED];

    // ---- Sides of the conversation -----------------------------------------
    public const SIDE_OWNER  = 'owner';
    public const SIDE_AGENT  = 'agent';
    public const SIDE_SYSTEM = 'system';

    protected $fillable = [
        'reference',
        'ticketable_type',
        'ticketable_id',
        'portal',
        'subject',
        'category',
        'priority',
        'status',
        'related_type',
        'related_id',
        'assignee_type',
        'assignee_id',
        'last_message_at',
        'last_reply_side',
        'closed_at',
        'meta',
        'first_response_due_at',
        'resolution_due_at',
        'first_responded_at',
        'resolved_at',
        'sla_alerted',
        'csat_rating',
        'csat_comment',
        'csat_at',
        'csat_requested_at',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'closed_at'       => 'datetime',
            'meta'            => 'array',
            // SLA / CSAT (§16.8) — empty unless `tickets.sla` / `tickets.csat` are on.
            'first_response_due_at' => 'datetime',
            'resolution_due_at'     => 'datetime',
            'first_responded_at'    => 'datetime',
            'resolved_at'           => 'datetime',
            'sla_alerted'           => 'array',
            'csat_rating'           => 'integer',
            'csat_at'               => 'datetime',
            'csat_requested_at'     => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Ticket $ticket) {
            $ticket->reference ??= static::newReference();
        });
    }

    /**
     * A short, unique, human-readable code. Six base-32-ish characters with the
     * look-alikes (0/O, 1/I/L) taken out, because this is the string a customer
     * reads to support over the phone.
     */
    public static function newReference(): string
    {
        $prefix = (string) config('dynamic-ui.tickets.reference_prefix', 'T-');
        $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

        do
        {
            $code = '';
            for ($i = 0; $i < 6; $i++)
            {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $reference = $prefix . $code;
        }
        while (static::query()->where('reference', $reference)->exists());

        return $reference;
    }

    // ---- Relationships ------------------------------------------------------

    /** Whoever raised it. */
    public function ticketable(): MorphTo
    {
        return $this->morphTo();
    }

    /** What it is about (an order, a booking …), when the owner linked one. */
    public function related(): MorphTo
    {
        return $this->morphTo();
    }

    /** The agent handling it. */
    public function assignee(): MorphTo
    {
        return $this->morphTo();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class, 'ticket_id')->oldest()->orderBy('id');
    }

    /** Ordered by time, not by key: UUIDs only sort by time on some generators. */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(TicketMessage::class, 'ticket_id')->latestOfMany(['created_at', 'id']);
    }

    /**
     * The newest message an OWNER may see — the inbox preview. Internal notes are
     * excluded here, not filtered later: a preview built from `latestMessage` would
     * put an agent's note to colleagues on the customer's ticket list.
     */
    public function latestPublicMessage(): HasOne
    {
        return $this->hasOne(TicketMessage::class, 'ticket_id')->ofMany(
            ['created_at' => 'max', 'id' => 'max'],
            fn (Builder $query) => $query->where('is_internal', false)->where('side', '!=', self::SIDE_SYSTEM),
        );
    }

    // ---- Scopes -------------------------------------------------------------

    /**
     * Tickets raised by one owner.
     *
     * The key is cast to a string because the column is one: comparing a varchar
     * to an integer makes MySQL convert every row, which skips the index.
     */
    public function scopeOwnedBy(Builder $query, Model $owner): Builder
    {
        return $query
            ->where('ticketable_type', $owner->getMorphClass())
            ->where('ticketable_id', (string) $owner->getKey());
    }

    public function scopeAssignedTo(Builder $query, Model $agent): Builder
    {
        return $query
            ->where('assignee_type', $agent->getMorphClass())
            ->where('assignee_id', (string) $agent->getKey());
    }

    // ---- State --------------------------------------------------------------

    public function isClosed(): bool
    {
        return in_array($this->status, self::CLOSED_STATUSES, true);
    }

    public function isOwnedBy(?Model $model): bool
    {
        return $model !== null
            && $this->ticketable_type === $model->getMorphClass()
            && (string) $this->ticketable_id === (string) $model->getKey();
    }

    public function isAssignedTo(?Model $model): bool
    {
        return $model !== null
            && $this->assignee_type === $model->getMorphClass()
            && (string) $this->assignee_id === (string) $model->getKey();
    }

    /** Snake-cased owner kind ("customer", "driver") — what labels and links key on. */
    public function ownerKind(): ?string
    {
        return TicketParticipant::kind($this->ticketable_type);
    }

    // ---- Labels -------------------------------------------------------------
    // The API the ariya-tech apps' own Ticket models had, so code that read
    // `$ticket->status_label` or `Ticket::statusLabelColors()` keeps working after
    // moving onto the package. All of it delegates to TicketOptions.

    public function getStatusLabelAttribute(): ?string
    {
        return TicketOptions::statusLabel($this->status);
    }

    public function getPriorityLabelAttribute(): ?string
    {
        return TicketOptions::priorityLabel($this->priority);
    }

    public function getCategoryLabelAttribute(): ?string
    {
        return TicketOptions::categoryLabel($this->category);
    }

    public function getOwnerTypeLabelAttribute(): ?string
    {
        return TicketParticipant::kindLabel($this->ticketable_type);
    }

    public static function statusLabel(?string $value): ?string
    {
        return TicketOptions::statusLabel($value);
    }

    public static function priorityLabel(?string $value): ?string
    {
        return TicketOptions::priorityLabel($value);
    }

    public static function categoryLabel(?string $value): ?string
    {
        return TicketOptions::categoryLabel($value);
    }

    public static function statusLabelColors(): array
    {
        return TicketOptions::statusLabelColors();
    }

    public static function priorityLabelColors(): array
    {
        return TicketOptions::priorityLabelColors();
    }

    public static function statusOptions(?string $selected = null): array
    {
        return TicketOptions::selectOptions(TicketOptions::KIND_STATUS, $selected);
    }

    public static function priorityOptions(?string $selected = null): array
    {
        return TicketOptions::selectOptions(TicketOptions::KIND_PRIORITY, $selected);
    }

    // ---- Admin index table --------------------------------------------------

    /**
     * The ticket table for a portal — the agent inbox, or an owner's own list.
     *
     * `$guard` is the {@see SearchableModel} signature; a portal KEY is accepted
     * there (`Ticket::table('customer')`), and anything else means the default
     * agent portal.
     */
    public static function table(string $guard = 'admin'): DynamicTable
    {
        return TicketTable::build(TicketPortal::find($guard) ?? TicketPortal::defaultAgent());
    }

    public static function indexResource(): ?string
    {
        return TicketIndexResource::class;
    }
}
