<?php

namespace AriyaTech\DynamicUI\Concerns;

use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * For any model that can RAISE support tickets — a customer, a driver, a `User`.
 *
 *   class Customer extends Authenticatable {
 *       use HasTickets;
 *   }
 *
 *   $customer->tickets()->where('status', 'open')->count();
 *
 * Optional: the ticket endpoints work for any authenticated model without it.
 * It only adds the inverse relation, for host screens that list a person's
 * tickets (a customer's show page).
 *
 * A model can also define `ticketDisplayName(): ?string` to control how it is
 * named on a ticket; otherwise `name`, then first + last name, then email.
 */
trait HasTickets
{
    public function tickets(): MorphMany
    {
        return $this->morphMany(Ticket::class, 'ticketable')->latest('last_message_at');
    }
}
