<?php

namespace AriyaTech\DynamicUI\Tests\Tickets;

use AriyaTech\DynamicUI\Concerns\HasTickets;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;

/** An owner kind. Snake-cased "test_customer" is what labels and `owned_by` key on. */
class TestCustomer extends User
{
    use HasTickets;

    protected $table = 'test_customers';
    protected $guarded = [];
}

/** The support staff model — a different class, so assignment can be checked against it. */
class TestAgent extends User
{
    protected $table = 'test_agents';
    protected $guarded = [];
}

class TestOrder extends Model
{
    protected $table = 'test_orders';
    protected $guarded = [];
}
