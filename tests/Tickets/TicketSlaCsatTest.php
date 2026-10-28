<?php

namespace AriyaTech\DynamicUI\Tests\Tickets;

use AriyaTech\DynamicUI\Events\Tickets\TicketRatingRequested;
use AriyaTech\DynamicUI\Events\Tickets\TicketSlaBreached;
use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use AriyaTech\DynamicUI\Support\Tickets\TicketSla;
use Illuminate\Support\Facades\Event;

/**
 * SLA (`tickets.sla`) and CSAT (`tickets.csat`) — the rules ariya-tech's own
 * TicketLifecycle had, now on every path through TicketService.
 */
class TicketSlaCsatTest extends TicketsTestCase
{
    public function test_deadlines_follow_the_priority_until_the_first_reply(): void
    {
        $this->freezeSecond();
        $ticket = $this->open(TestCustomer::create(['name' => 'Sara']), ['priority' => 'high']);
        $model = Ticket::findOrFail($ticket['id']);

        $this->assertTrue($model->first_response_due_at->eq(now()->addHours(4)));
        $this->assertTrue($model->resolution_due_at->eq(now()->addHours(24)));
        $this->assertSame($model->first_response_due_at->toJSON(), $ticket['reply_expected_by']);

        $agent = TestAgent::create(['name' => 'Lana']);
        $this->actingAs($agent, 'agents')->postJson("/api/admin/tickets/{$ticket['id']}/update", ['priority' => 'low'])->assertOk();
        $this->assertTrue($model->fresh()->first_response_due_at->eq(now()->addHours(48)));

        // An internal note is not a reply…
        $this->actingAs($agent, 'agents')->postJson("/api/admin/tickets/{$ticket['id']}/reply", ['body' => 'note', 'internal' => true]);
        $this->assertNull($model->fresh()->first_responded_at);

        // …a public one is, and the promise no longer moves with the priority.
        $this->actingAs($agent, 'agents')->postJson("/api/admin/tickets/{$ticket['id']}/reply", ['body' => 'Hi'])->assertOk();
        $this->assertNotNull($model->fresh()->first_responded_at);
        $this->actingAs($agent, 'agents')->postJson("/api/admin/tickets/{$ticket['id']}/update", ['priority' => 'urgent'])->assertOk();
        $this->assertTrue($model->fresh()->first_response_due_at->eq(now()->addHours(48)));
    }

    public function test_state_and_breach_announcements(): void
    {
        Event::fake([TicketSlaBreached::class]);
        $this->freezeSecond();
        $ticket = $this->open(TestCustomer::create(['name' => 'Sara']), ['priority' => 'high']);
        $model = fn () => Ticket::findOrFail($ticket['id']);

        $this->assertSame(TicketSla::ON_TRACK, TicketSla::state($model()));

        $this->travel(3)->hours();
        $this->assertSame(TicketSla::DUE_SOON, TicketSla::state($model()));

        $this->travel(2)->hours();
        $this->assertSame(TicketSla::BREACHED, TicketSla::state($model()));

        $this->artisan('dynamic-ui:tickets-sla')->assertSuccessful();
        $this->artisan('dynamic-ui:tickets-sla')->assertSuccessful();
        Event::assertDispatchedTimes(TicketSlaBreached::class, 1);
        Event::assertDispatched(TicketSlaBreached::class, fn ($e) => $e->kind === 'response');

        // Agents see it; the owner portal never receives `sla`.
        $agentView = $this->actingAs(TestAgent::create(['name' => 'Lana']), 'agents')->getJson("/api/admin/tickets/{$ticket['id']}")->json('ticket');
        $this->assertSame('breached', $agentView['sla']['state']);
        $row = $this->actingAs(TestAgent::first(), 'agents')->getJson('/api/admin/tickets')->json('tickets.data.0');
        $this->assertSame('breached', $row['sla']);
        $this->assertArrayNotHasKey('sla', $this->actingAs(TestCustomer::first(), 'customers')->getJson("/api/customer/tickets/{$ticket['id']}")->json('ticket'));
    }

    public function test_reopening_owes_a_fresh_resolution_window(): void
    {
        $this->freezeSecond();
        $customer = TestCustomer::create(['name' => 'Sara']);
        $ticket = $this->open($customer);
        $agent = TestAgent::create(['name' => 'Lana']);

        $this->actingAs($agent, 'agents')->postJson("/api/admin/tickets/{$ticket['id']}/update", ['status' => 'resolved']);
        $this->assertNotNull(Ticket::findOrFail($ticket['id'])->resolved_at);

        $this->travel(5)->days();
        $this->actingAs($customer, 'customers')->postJson("/api/customer/tickets/{$ticket['id']}/reply", ['body' => 'Still broken']);

        $model = Ticket::findOrFail($ticket['id']);
        $this->assertNull($model->resolved_at);
        $this->assertTrue($model->resolution_due_at->eq(now()->addHours(72)));
    }

    public function test_the_owner_is_asked_once_and_can_rate_only_a_resolved_ticket(): void
    {
        Event::fake([TicketRatingRequested::class]);
        $customer = TestCustomer::create(['name' => 'Sara']);
        $ticket = $this->open($customer);
        $agent = TestAgent::create(['name' => 'Lana']);

        $this->actingAs($customer, 'customers')
            ->postJson("/api/customer/tickets/{$ticket['id']}/rating", ['rating' => 5])
            ->assertStatus(422);

        $this->actingAs($agent, 'agents')->postJson("/api/admin/tickets/{$ticket['id']}/update", ['status' => 'resolved']);
        $this->actingAs($customer, 'customers')->postJson("/api/customer/tickets/{$ticket['id']}/reply", ['body' => 'hm']);
        $this->actingAs($agent, 'agents')->postJson("/api/admin/tickets/{$ticket['id']}/update", ['status' => 'closed']);
        Event::assertDispatchedTimes(TicketRatingRequested::class, 1);

        $rated = $this->actingAs($customer, 'customers')
            ->postJson("/api/customer/tickets/{$ticket['id']}/rating", ['rating' => 4, 'comment' => 'Quick'])
            ->assertOk()
            ->json('ticket.csat');
        $this->assertSame(4, $rated['rating']);
        $this->assertSame('Quick', $rated['comment']);

        $this->actingAs($customer, 'customers')
            ->postJson("/api/customer/tickets/{$ticket['id']}/rating", ['rating' => 9])
            ->assertStatus(422);
    }
}
