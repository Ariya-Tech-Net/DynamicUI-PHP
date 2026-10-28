<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The support-ticket store (`dynamic-ui.tickets`).
 *
 * Every party on a ticket is POLYMORPHIC — the owner who raised it, the agent it is
 * assigned to, the author of each message, and the record it is "about" (an order,
 * a booking). That is the whole point of shipping this in the package: a customer,
 * a driver, a vendor or a plain `User` can raise one, and whichever model a host's
 * support staff are (`Admin`, `User` with a role) answers it, without a column per
 * kind of person.
 *
 * The `*_id` halves are STRINGS, not `morphs()` / `uuidMorphs()`. Hosts mix key
 * shapes — otlub's admins are UUIDs while other people are bigints — and a single
 * column has to hold both. A bigint morph would reject the UUID; a UUID morph would
 * reject the integer on Postgres.
 *
 * Created whether or not the feature is enabled, for the same reason as the
 * platform settings table: a migration gated on an env flag leaves an install that
 * flips the flag later with no table and nothing left to run.
 */
return new class () extends Migration
{
    public function up(): void
    {
        Schema::create('dynamic_ui_tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // Short human code ("T-7F3A2C") read out over the phone — a UUID is not.
            $table->string('reference', 32)->unique();

            // Who raised it, and from which portal (`customer`, `driver`, …).
            $table->string('ticketable_type');
            $table->string('ticketable_id', 64);
            $table->string('portal', 64)->nullable();

            $table->string('subject');
            $table->string('category', 64);
            $table->string('priority', 32);
            $table->string('status', 32);

            // What it is about — optional, e.g. an order.
            $table->string('related_type')->nullable();
            $table->string('related_id', 64)->nullable();

            // The agent handling it — any model the agent portal authenticates.
            $table->string('assignee_type')->nullable();
            $table->string('assignee_id', 64)->nullable();

            // Drives the inbox ordering and the "awaiting reply" hint.
            $table->timestamp('last_message_at')->nullable();
            $table->string('last_reply_side', 16)->nullable();
            $table->timestamp('closed_at')->nullable();

            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['ticketable_type', 'ticketable_id']);
            $table->index(['related_type', 'related_id']);
            $table->index(['assignee_type', 'assignee_id']);
            $table->index(['status', 'priority']);
            $table->index('last_message_at');
        });

        Schema::create('dynamic_ui_ticket_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ticket_id')->constrained('dynamic_ui_tickets')->cascadeOnDelete();

            // Null for a `system` entry (a status change), which has no author.
            $table->string('sender_type')->nullable();
            $table->string('sender_id', 64)->nullable();
            // owner | agent | system — which SIDE of the conversation it came from.
            // Stored rather than derived because one model can sit on both sides in
            // a host where staff and customers are the same `User` class.
            $table->string('side', 16);

            $table->text('body');
            // An agent's note to other agents. Never sent to the owner's portal.
            $table->boolean('is_internal')->default(false);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['ticket_id', 'created_at']);
            $table->index(['sender_type', 'sender_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dynamic_ui_ticket_messages');
        Schema::dropIfExists('dynamic_ui_tickets');
    }
};
