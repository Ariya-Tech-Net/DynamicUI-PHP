<?php

namespace AriyaTech\DynamicUI\Tests\Tickets;

use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * `dynamic-ui:tickets-import` against the legacy schema the ariya-tech apps share
 * (uuidMorphs owner, a related FK, assigned_admin_id, optional SLA / CSAT columns).
 */
class LegacyImportTest extends TicketsTestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('dynamic-ui.tickets.legacy', [
            'agent_model'     => TestAgent::class,
            'assignee_column' => 'assigned_admin_id',
            'related'         => ['order_id' => TestOrder::class],
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('tickets', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('ticketable_type');
            $t->string('ticketable_id');
            $t->string('subject');
            $t->string('category');
            $t->string('priority');
            $t->string('status');
            $t->string('order_id')->nullable();
            $t->string('assigned_admin_id')->nullable();
            $t->timestamp('last_message_at')->nullable();
            $t->unsignedTinyInteger('csat_rating')->nullable();
            $t->timestamp('first_response_due_at')->nullable();
            $t->timestamps();
        });
        Schema::create('ticket_messages', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('ticket_id');
            $t->string('sender_type');
            $t->string('sender_id');
            $t->text('body');
            $t->timestamps();
        });
    }

    public function test_it_imports_maps_and_drops_only_when_verified(): void
    {
        $customer = TestCustomer::create(['name' => 'Sara']);
        $agent = TestAgent::create(['name' => 'Lana']);
        $id = (string) Str::uuid();
        $due = now()->addHour()->startOfSecond();

        DB::table('tickets')->insert([
            'id' => $id, 'ticketable_type' => $customer->getMorphClass(), 'ticketable_id' => $customer->id,
            'subject' => 'Late', 'category' => 'other', 'priority' => 'high', 'status' => 'resolved',
            'order_id' => '42', 'assigned_admin_id' => $agent->id, 'last_message_at' => now(),
            'csat_rating' => 5, 'first_response_due_at' => $due, 'created_at' => now()->subDay(), 'updated_at' => now(),
        ]);
        DB::table('ticket_messages')->insert([
            ['id' => (string) Str::uuid(), 'ticket_id' => $id, 'sender_type' => $customer->getMorphClass(), 'sender_id' => $customer->id, 'body' => 'Where?', 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()],
            ['id' => (string) Str::uuid(), 'ticket_id' => $id, 'sender_type' => $agent->getMorphClass(), 'sender_id' => $agent->id, 'body' => 'Here', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->artisan('dynamic-ui:tickets-import', ['--dry-run' => true])->expectsOutput('To copy: 1 ticket(s), 2 message(s).');
        $this->assertSame(0, Ticket::count());

        $this->artisan('dynamic-ui:tickets-import')->assertSuccessful();
        $this->artisan('dynamic-ui:tickets-import')->expectsOutput('To copy: 0 ticket(s), 0 message(s).');

        $ticket = Ticket::with('messages')->findOrFail($id);
        $this->assertSame('test_customer', $ticket->portal);
        $this->assertSame('42', $ticket->related_id);
        $this->assertTrue($ticket->isAssignedTo($agent));
        $this->assertSame(5, $ticket->csat_rating);
        $this->assertTrue($ticket->first_response_due_at->eq($due));
        $this->assertSame(['owner', 'agent'], $ticket->messages->pluck('side')->all());
        $this->assertSame('agent', $ticket->last_reply_side);
        $this->assertTrue(Schema::hasTable('tickets'));

        $this->artisan('dynamic-ui:tickets-import', ['--drop' => true])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('tickets'));
        $this->assertFalse(Schema::hasTable('ticket_messages'));
    }
}
