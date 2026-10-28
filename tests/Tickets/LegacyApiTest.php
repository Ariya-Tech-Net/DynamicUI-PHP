<?php

namespace AriyaTech\DynamicUI\Tests\Tickets;

use AriyaTech\DynamicUI\Models\Ticket\Ticket;

/**
 * The surface the ariya-tech apps' own Ticket models had (label accessors, colour
 * maps, priority constants) and the owner portal answering a §4 table request —
 * what lets a host move onto the package by swapping an import.
 */
class LegacyApiTest extends TicketsTestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('dynamic-ui.tickets.portals.customer.ticket_link', '/tickets/:id');
        $app['config']->set('dynamic-ui.tickets.categories', ['general', 'warranty', 'other']);
        $app['config']->set('dynamic-ui.tickets.portals.customer.categories', ['general', 'other']);
    }

    public function test_label_accessors_and_static_maps(): void
    {
        $ticket = Ticket::findOrFail($this->open(TestCustomer::create(['name' => 'Sara']), ['priority' => Ticket::PRIORITY_HIGH])['id']);

        $this->assertSame('Open', $ticket->status_label);
        $this->assertSame('High', $ticket->priority_label);
        $this->assertSame('General', $ticket->category_label);
        $this->assertArrayHasKey('Open', Ticket::statusLabelColors());
        $this->assertArrayHasKey('High', Ticket::priorityLabelColors());
        $this->assertSame('In progress', Ticket::statusLabel(Ticket::STATUS_IN_PROGRESS));
    }

    public function test_a_portal_picks_only_its_categories_and_lands_in_the_thread(): void
    {
        $sara = TestCustomer::create(['name' => 'Sara']);

        $meta = $this->actingAs($sara, 'customers')->getJson('/api/customer/tickets/meta')->json('meta.categories');
        $this->assertSame(['general', 'other'], array_column($meta, 'value'));

        $this->actingAs($sara, 'customers')
            ->postJson('/api/customer/tickets', ['subject' => 'x', 'body' => 'y', 'category' => 'warranty'])
            ->assertStatus(422);

        $created = $this->actingAs($sara, 'customers')
            ->postJson('/api/customer/tickets', ['subject' => 'x', 'body' => 'y'])
            ->assertCreated()
            ->json();
        $this->assertSame('/tickets/' . $created['ticket']['id'], $created['redirect_to']);
    }

    public function test_an_owner_table_has_no_agent_columns_and_answers_the_filter_request(): void
    {
        $sara = TestCustomer::create(['name' => 'Sara']);
        $this->open($sara, ['subject' => 'Mine']);
        $this->open(TestCustomer::create(['name' => 'Omar']), ['subject' => 'Not mine']);

        $columns = collect(Ticket::table('customer')->toArray()['columns'])->pluck('search_key')->all();
        $this->assertNotContains('owner', $columns);
        $this->assertNotContains('assignee', $columns);

        $rows = $this->actingAs($sara, 'customers')
            ->getJson('/api/customer/tickets?' . http_build_query(['filters' => json_encode([]), 'sort_column' => 'last_message_at', 'sort_direction' => 'desc']))
            ->assertOk()
            ->json('tickets.data');

        $this->assertCount(1, $rows);
        $this->assertSame('Mine', $rows[0]['subject']);
        // A link to the thread, never a delete.
        $this->assertCount(1, $rows[0]['actions']);
        $this->assertStringContainsString('/tickets/', $rows[0]['actions'][0]['link']);
    }
}
