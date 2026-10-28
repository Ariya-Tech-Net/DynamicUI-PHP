<?php

namespace AriyaTech\DynamicUI\Tests\Tickets;

use AriyaTech\DynamicUI\Events\Tickets\TicketOpened;
use AriyaTech\DynamicUI\Events\Tickets\TicketUpdated;
use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use AriyaTech\DynamicUI\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

require_once __DIR__ . '/Fixtures.php';

/**
 * The ticket portals end to end: an owner portal (customers) and an agent portal
 * (staff), on two guards with two different models — the shape every host has.
 *
 * Most of what is asserted here is a BOUNDARY: an owner cannot reach another
 * owner's ticket, cannot see an internal note by any route (thread, preview,
 * count), cannot link someone else's order, and an agent cannot assign a ticket
 * to a customer by sending a customer's id.
 */
class TicketApiTest extends TestCase
{
    use RefreshDatabase;

    protected function defineEnvironment($app): void
    {
        $config = $app['config'];

        $config->set('database.default', 'testing');
        $config->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);

        $config->set('auth.providers.customers', ['driver' => 'eloquent', 'model' => TestCustomer::class]);
        $config->set('auth.providers.agents', ['driver' => 'eloquent', 'model' => TestAgent::class]);
        $config->set('auth.guards.customers', ['driver' => 'session', 'provider' => 'customers']);
        $config->set('auth.guards.agents', ['driver' => 'session', 'provider' => 'agents']);

        $config->set('dynamic-ui.tickets.enabled', true);
        $config->set('dynamic-ui.tickets.portals', [
            'customer' => ['role' => 'owner', 'guard' => 'customers', 'prefix' => 'api/customer/tickets'],
            'admin'    => [
                'role'        => 'agent',
                'guard'       => 'agents',
                'prefix'      => 'api/admin/tickets',
                'as'          => 'admin.tickets',
                'ticket_link' => '/tickets/:id',
                'owner_links' => ['test_customer' => '/customers/:id/show'],
            ],
        ]);
        $config->set('dynamic-ui.tickets.related_aliases', ['order_id' => 'order']);
        $config->set('dynamic-ui.tickets.related', [
            'order' => [
                'model'    => TestOrder::class,
                'label'    => 'reference',
                'owned_by' => ['test_customer' => 'customer_id'],
                'links'    => ['admin' => '/orders/:id/show', 'customer' => '/orders/:id'],
            ],
        ]);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['test_customers', 'test_agents'] as $table)
        {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->string('name');
                $t->string('email')->nullable();
                $t->string('password')->nullable();
                $t->timestamps();
            });
        }

        Schema::create('test_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id');
            $t->string('reference');
            $t->timestamps();
        });
    }

    private function customer(string $name = 'Sara'): TestCustomer
    {
        return TestCustomer::create(['name' => $name]);
    }

    private function agent(string $name = 'Support Ali'): TestAgent
    {
        return TestAgent::create(['name' => $name]);
    }

    private function open(TestCustomer $customer, array $data = []): array
    {
        return $this->actingAs($customer, 'customers')
            ->postJson('/api/customer/tickets', $data + ['subject' => 'Missing item', 'body' => 'The bread was not in the bag.'])
            ->assertCreated()
            ->json('ticket');
    }

    public function test_it_mounts_one_route_group_per_portal_with_its_names(): void
    {
        $this->assertTrue(Route::has('dynamic-ui.tickets.customer.store'));
        $this->assertTrue(Route::has('dynamic-ui.tickets.customer.close'));
        $this->assertFalse(Route::has('dynamic-ui.tickets.customer.destroy'));

        // `as` keeps the names a host's permission system already gates on.
        $this->assertTrue(Route::has('admin.tickets.inline'));
        $this->assertTrue(Route::has('admin.tickets.destroy'));
        $this->assertFalse(Route::has('admin.tickets.store'));
    }

    public function test_an_owner_opens_a_ticket_with_its_first_message(): void
    {
        Event::fake([TicketOpened::class]);
        $customer = $this->customer();

        $ticket = $this->open($customer, ['priority' => 'high', 'category' => 'payment']);

        $this->assertMatchesRegularExpression('/^T-[2-9A-Z]{6}$/', $ticket['reference']);
        $this->assertSame('open', $ticket['status']);
        $this->assertSame('high', $ticket['priority']);
        $this->assertSame('Payment', $ticket['category_label']);
        $this->assertSame('test_customer', $ticket['owner']['kind']);
        $this->assertSame('Sara', $ticket['owner']['name']);
        $this->assertSame('agent', $ticket['awaiting']);
        $this->assertCount(1, $ticket['messages']);
        $this->assertTrue($ticket['messages'][0]['is_mine']);
        $this->assertSame('owner', $ticket['messages'][0]['side']);
        // Never on an owner portal.
        $this->assertArrayNotHasKey('assignee', $ticket);
        $this->assertTrue($ticket['permissions']['can_close']);
        $this->assertFalse($ticket['permissions']['can_internal']);

        Event::assertDispatched(TicketOpened::class);
        $this->assertSame('customer', Ticket::first()->portal);
    }

    public function test_an_unconfigured_priority_or_category_is_refused(): void
    {
        $this->actingAs($this->customer(), 'customers')
            ->postJson('/api/customer/tickets', ['subject' => 'x', 'body' => 'y', 'priority' => 'critical', 'category' => 'nope'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['priority', 'category']);
    }

    public function test_an_owner_only_reaches_their_own_tickets(): void
    {
        $sara = $this->customer('Sara');
        $omar = $this->customer('Omar');
        $ticket = $this->open($sara);

        $this->actingAs($omar, 'customers')->getJson("/api/customer/tickets/{$ticket['id']}")->assertNotFound();
        $this->actingAs($omar, 'customers')->postJson("/api/customer/tickets/{$ticket['id']}/reply", ['body' => 'hi'])->assertNotFound();
        $this->actingAs($omar, 'customers')->getJson('/api/customer/tickets')->assertOk()->assertJsonCount(0, 'tickets.data');
        $this->actingAs($sara, 'customers')->getJson('/api/customer/tickets')->assertOk()->assertJsonCount(1, 'tickets.data');
    }

    public function test_the_owner_token_cannot_reach_the_agent_portal(): void
    {
        $this->open($customer = $this->customer());

        $this->actingAs($customer, 'customers')->getJson('/api/admin/tickets')->assertUnauthorized();
    }

    public function test_an_internal_note_never_reaches_the_owner(): void
    {
        $customer = $this->customer();
        $agent = $this->agent();
        $ticket = $this->open($customer);

        $this->actingAs($agent, 'agents')
            ->postJson("/api/admin/tickets/{$ticket['id']}/reply", ['body' => 'Customer is rude, check order history', 'internal' => true])
            ->assertOk();

        $thread = $this->actingAs($customer, 'customers')->getJson("/api/customer/tickets/{$ticket['id']}")->json('ticket');
        $this->assertCount(1, $thread['messages']);
        $this->assertStringNotContainsString('rude', json_encode($thread));
        // A note changes nothing the owner can see — not even the status.
        $this->assertSame('open', $thread['status']);

        $row = $this->actingAs($customer, 'customers')->getJson('/api/customer/tickets')->json('tickets.data.0');
        $this->assertSame(1, $row['messages_count']);
        $this->assertStringNotContainsString('rude', json_encode($row));

        // …while the agent does see it.
        $agentView = $this->actingAs($agent, 'agents')->getJson("/api/admin/tickets/{$ticket['id']}")->json('ticket');
        $this->assertTrue(collect($agentView['messages'])->contains('is_internal', true));
    }

    public function test_an_owner_cannot_send_an_internal_note(): void
    {
        $customer = $this->customer();
        $ticket = $this->open($customer);

        $this->actingAs($customer, 'customers')
            ->postJson("/api/customer/tickets/{$ticket['id']}/reply", ['body' => 'x', 'internal' => true])
            ->assertStatus(422);
    }

    public function test_the_workflow_moves_with_the_conversation(): void
    {
        Event::fake([TicketUpdated::class]);
        $customer = $this->customer();
        $agent = $this->agent();
        $ticket = $this->open($customer);

        // The first agent reply picks the ticket up…
        $afterReply = $this->actingAs($agent, 'agents')
            ->postJson("/api/admin/tickets/{$ticket['id']}/reply", ['body' => 'Sorry! Refunding now.'])
            ->json('ticket');
        $this->assertSame('in_progress', $afterReply['status']);
        $this->assertSame('owner', $afterReply['awaiting']);

        // …and leaves a system entry the owner can read.
        $event = collect($afterReply['messages'])->firstWhere('side', 'system');
        $this->assertSame(['type' => 'status', 'from' => 'open', 'to' => 'in_progress', 'from_label' => 'Open', 'to_label' => 'In progress'], $event['event']);

        $this->actingAs($agent, 'agents')->postJson("/api/admin/tickets/{$ticket['id']}/update", ['status' => 'resolved'])->assertOk();
        $this->assertNotNull(Ticket::first()->closed_at);

        // An owner reply on a resolved ticket reopens it.
        $reopened = $this->actingAs($customer, 'customers')
            ->postJson("/api/customer/tickets/{$ticket['id']}/reply", ['body' => 'Still not refunded'])
            ->json('ticket');
        $this->assertSame('open', $reopened['status']);
        $this->assertNull(Ticket::first()->closed_at);

        Event::assertDispatchedTimes(TicketUpdated::class, 3);
    }

    public function test_an_owner_closes_their_ticket(): void
    {
        $customer = $this->customer();
        $ticket = $this->open($customer);

        $closed = $this->actingAs($customer, 'customers')->postJson("/api/customer/tickets/{$ticket['id']}/close")->assertOk()->json('ticket');

        $this->assertSame('closed', $closed['status']);
        $this->assertFalse($closed['permissions']['can_close']);
    }

    public function test_inline_edits_are_limited_to_triage_columns_and_their_own_values(): void
    {
        $ticket = $this->open($this->customer());
        $agent = $this->agent();

        $this->actingAs($agent, 'agents')
            ->postJson('/api/admin/tickets/inline', ['id' => $ticket['id'], 'column' => 'subject', 'value' => 'pwned'])
            ->assertStatus(422);

        // A priority is not a legal status.
        $this->actingAs($agent, 'agents')
            ->postJson('/api/admin/tickets/inline', ['id' => $ticket['id'], 'column' => 'status', 'value' => 'high'])
            ->assertStatus(422);

        $this->actingAs($agent, 'agents')
            ->postJson('/api/admin/tickets/inline', ['id' => $ticket['id'], 'column' => 'priority', 'value' => 'urgent'])
            ->assertOk();

        $this->assertSame('urgent', Ticket::first()->priority);
        $this->assertSame('Missing item', Ticket::first()->subject);
    }

    public function test_assignment_resolves_against_the_agents_own_model(): void
    {
        $customer = $this->customer();
        $ticket = $this->open($customer);
        $agent = $this->agent();
        $colleague = $this->agent('Support Lana');

        $mine = $this->actingAs($agent, 'agents')->postJson("/api/admin/tickets/{$ticket['id']}/update", ['assignee' => 'me'])->json('ticket');
        $this->assertTrue($mine['assignee']['is_me']);

        $theirs = $this->actingAs($agent, 'agents')->postJson("/api/admin/tickets/{$ticket['id']}/update", ['assignee' => (string) $colleague->id])->json('ticket');
        $this->assertSame('Support Lana', $theirs['assignee']['name']);
        $this->assertFalse($theirs['assignee']['is_me']);

        // An id that only exists as a CUSTOMER is not an agent.
        TestAgent::query()->whereKey($colleague->id)->delete();
        $this->actingAs($agent, 'agents')
            ->postJson("/api/admin/tickets/{$ticket['id']}/update", ['assignee' => (string) $customer->id + 100])
            ->assertStatus(422);

        $none = $this->actingAs($agent, 'agents')->postJson("/api/admin/tickets/{$ticket['id']}/update", ['assignee' => null])->json('ticket');
        $this->assertNull($none['assignee']);
    }

    public function test_an_owner_can_only_link_their_own_order(): void
    {
        $sara = $this->customer('Sara');
        $omar = $this->customer('Omar');
        $hers = TestOrder::create(['customer_id' => $sara->id, 'reference' => 'OT-1042']);
        $his = TestOrder::create(['customer_id' => $omar->id, 'reference' => 'OT-2000']);

        $ticket = $this->open($sara, ['related_type' => 'order', 'related_id' => (string) $hers->id]);
        $this->assertSame(['type' => 'order', 'id' => (string) $hers->id, 'label' => 'OT-1042', 'url' => "/orders/{$hers->id}"], $ticket['related']);

        $this->actingAs($sara, 'customers')
            ->postJson('/api/customer/tickets', ['subject' => 'x', 'body' => 'y', 'related_type' => 'order', 'related_id' => (string) $his->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('related_id');

        $agentView = $this->actingAs($this->agent(), 'agents')->getJson("/api/admin/tickets/{$ticket['id']}")->json('ticket');
        $this->assertSame("/orders/{$hers->id}/show", $agentView['related']['url']);
        $this->assertSame("/customers/{$sara->id}/show", $agentView['owner']['url']);
    }

    public function test_a_legacy_alias_field_links_through_the_same_ownership_check(): void
    {
        $sara = $this->customer('Sara');
        $hers = TestOrder::create(['customer_id' => $sara->id, 'reference' => 'OT-1042']);
        $his = TestOrder::create(['customer_id' => $this->customer('Omar')->id, 'reference' => 'OT-2000']);

        $ticket = $this->open($sara, ['order_id' => $hers->id]);
        $this->assertSame('OT-1042', $ticket['related']['label']);

        $this->actingAs($sara, 'customers')
            ->postJson('/api/customer/tickets', ['subject' => 'x', 'body' => 'y', 'order_id' => $his->id])
            ->assertStatus(422)
            // Under the field the client sent, not the internal pair.
            ->assertJsonValidationErrors('order_id')
            ->assertJsonMissingValidationErrors('related_id');
    }

    public function test_the_agent_inbox_is_a_dynamic_table_and_a_dynamic_page(): void
    {
        $this->open($this->customer());
        $agent = $this->agent();

        $columns = collect($this->actingAs($agent, 'agents')->getJson('/api/admin/tickets/table-data')->assertOk()->json('table_data.columns'));
        $this->assertNotNull($columns->firstWhere('search_key', 'status'));

        $page = $this->actingAs($agent, 'agents')->getJson('/api/admin/tickets')->assertOk()->json('tickets');
        $this->assertSame(1, $page['total']);
        $row = $page['data'][0];
        $this->assertSame('Open', $row['status_label']);
        $this->assertTrue($row['awaiting']);
        $this->assertSame('/customers/1/show', $row['owner_name'][0]['link']);

        $resolved = $this->actingAs($agent, 'agents')->getJson('/api/dynamic-page?path=/tickets')->assertOk()->json('page');
        $this->assertSame('table', $resolved['type']);
    }

    public function test_an_owner_search_endpoint_makes_the_requester_a_filter(): void
    {
        config(['dynamic-ui.tickets.portals.admin.owner_search' => '/api/admin/owners']);
        $sara = $this->customer('Sara');
        $this->open($sara);
        $this->open($this->customer('Omar'));

        $column = collect(\AriyaTech\DynamicUI\Models\Ticket\Ticket::table('admin')->toArray()['columns'])->firstWhere('search_key', 'ticketable_id');
        $this->assertNotNull($column);
        $this->assertSame('owner_name', $column['display_key']);

        $filters = json_encode([['column' => 'ticketable_id', 'method' => 'equals', 'value' => (string) $sara->id]]);
        $rows = $this->actingAs($this->agent(), 'agents')->getJson('/api/admin/tickets?' . http_build_query(['filters' => $filters]))->assertOk()->json('tickets.data');
        $this->assertCount(1, $rows);
    }

    public function test_meta_describes_the_portal_vocabulary(): void
    {
        $meta = $this->actingAs($this->customer(), 'customers')->getJson('/api/customer/tickets/meta')->assertOk()->json('meta');

        $this->assertSame(['key' => 'customer', 'role' => 'owner'], $meta['portal']);
        $this->assertSame(['open', 'in_progress', 'resolved', 'closed'], array_column($meta['statuses'], 'value'));
        $this->assertSame('#FEE2E2', collect($meta['priorities'])->firstWhere('value', 'urgent')['color']['background_color']);
        $this->assertSame([['type' => 'order', 'label' => 'Order']], $meta['related']);
        // No server driver → the server-only languages are advertised as such, with no URL.
        $this->assertTrue($meta['voice']['enabled']);
        $this->assertNull($meta['voice']['transcribeUrl']);
        $this->assertSame(['ku'], $meta['voice']['serverLanguages']);
    }

    /** Hosts in strict mode throw on a missing attribute; naming a participant must not. */
    public function test_participants_are_named_under_strict_attribute_mode(): void
    {
        \Illuminate\Database\Eloquent\Model::preventAccessingMissingAttributes();

        try
        {
            $customer = $this->customer('Sara');
            $ticket = $this->open(TestCustomer::query()->select(['id', 'name'])->findOrFail($customer->id));

            $this->actingAs($this->agent(), 'agents')
                ->postJson("/api/admin/tickets/{$ticket['id']}/reply", ['body' => 'Hi'])
                ->assertOk()
                ->assertJsonPath('ticket.owner.name', 'Sara');
        }
        finally
        {
            \Illuminate\Database\Eloquent\Model::preventAccessingMissingAttributes(false);
        }
    }

    public function test_a_non_uuid_ticket_id_is_a_404_not_a_500(): void
    {
        $this->actingAs($this->customer(), 'customers')->getJson('/api/customer/tickets/1')->assertNotFound();
    }
}
