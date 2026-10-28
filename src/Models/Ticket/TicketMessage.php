<?php

namespace AriyaTech\DynamicUI\Models\Ticket;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One entry on a {@see Ticket}'s timeline: a message from the owner, a reply or an
 * internal note from an agent, or a `system` line recording a status change.
 *
 * `side` is stored, not derived from `sender_type`: a host whose staff and
 * customers are both `User` would otherwise have no way to tell them apart.
 */
class TicketMessage extends Model
{
    use HasUuids;

    protected $table = 'dynamic_ui_ticket_messages';

    protected $fillable = [
        'ticket_id',
        'sender_type',
        'sender_id',
        'side',
        'body',
        'is_internal',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'is_internal' => 'boolean',
            'meta'        => 'array',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id');
    }

    /** The author. Null for a system entry. */
    public function sender(): MorphTo
    {
        return $this->morphTo();
    }

    public function isFrom(?Model $model): bool
    {
        return $model !== null
            && $this->sender_type === $model->getMorphClass()
            && (string) $this->sender_id === (string) $model->getKey();
    }
}
