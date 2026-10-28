<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Service levels and satisfaction for tickets (`dynamic-ui.tickets.sla` / `.csat`,
 * both opt-in). Added whether or not either is enabled, for the same reason the
 * ticket tables are: an install that turns SLA on later must not be missing columns.
 *
 *   first_response_due_at / resolution_due_at — the two promises, from the priority
 *   first_responded_at / resolved_at           — when they were kept
 *   sla_alerted                                — which breaches were already announced
 *   csat_*                                     — the owner's 1–5 rating, asked once
 */
return new class () extends Migration
{
    public function up(): void
    {
        Schema::table('dynamic_ui_tickets', function (Blueprint $table) {
            $table->timestamp('first_response_due_at')->nullable();
            $table->timestamp('resolution_due_at')->nullable();
            $table->timestamp('first_responded_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->json('sla_alerted')->nullable();
            $table->unsignedTinyInteger('csat_rating')->nullable();
            $table->text('csat_comment')->nullable();
            $table->timestamp('csat_at')->nullable();
            $table->timestamp('csat_requested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('dynamic_ui_tickets', function (Blueprint $table) {
            $table->dropColumn([
                'first_response_due_at', 'resolution_due_at', 'first_responded_at', 'resolved_at',
                'sla_alerted', 'csat_rating', 'csat_comment', 'csat_at', 'csat_requested_at',
            ]);
        });
    }
};
