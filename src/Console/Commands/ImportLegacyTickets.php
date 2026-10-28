<?php

namespace AriyaTech\DynamicUI\Console\Commands;

use AriyaTech\DynamicUI\Models\Ticket\Ticket;
use AriyaTech\DynamicUI\Support\Tickets\TicketParticipant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Move a host's OWN pre-package tickets into the package tables — the
 * `tickets` / `ticket_messages` schema the ariya-tech apps grew before this
 * package shipped one. Configured by `dynamic-ui.tickets.legacy`:
 *
 *   'legacy' => [
 *       'agent_model'     => Admin::class,          // its messages are the agent side
 *       'assignee_column' => 'assigned_admin_id',   // → assignee (agent_model)
 *       'related'         => ['order_id' => Order::class],  // legacy FK → related record
 *   ],
 *
 * A command, not a migration: on production the copy is something you run, read the
 * counts of, check, and only then finish.
 *
 *   php artisan dynamic-ui:tickets-import --dry-run   # what would move
 *   php artisan dynamic-ui:tickets-import             # copy (re-runnable; existing ids skipped)
 *   php artisan dynamic-ui:tickets-import --drop      # copy, verify every row, drop the old tables
 *
 * Ids are kept, so saved links keep opening. SLA / CSAT columns are copied when the
 * legacy table has them.
 */
class ImportLegacyTickets extends Command
{
    protected $signature = 'dynamic-ui:tickets-import
        {--dry-run : Report what would be copied, change nothing}
        {--drop : After copying, verify every legacy row exists in the package tables and drop the legacy ones}';

    protected $description = 'Copy a host\'s legacy tickets / ticket_messages into the dynamic-ui ticket tables';

    /** Copied 1:1 when the legacy table has the column (ariya-tech's SLA / CSAT). */
    private const PASSTHROUGH = [
        'first_response_due_at', 'resolution_due_at', 'first_responded_at', 'resolved_at',
        'sla_alerted', 'csat_rating', 'csat_comment', 'csat_at', 'csat_requested_at',
    ];

    public function handle(): int
    {
        $config = (array) config('dynamic-ui.tickets.legacy', []);
        $tickets = $config['tickets_table'] ?? 'tickets';
        $messages = $config['messages_table'] ?? 'ticket_messages';

        if (! Schema::hasTable($tickets))
        {
            $this->info("No legacy `{$tickets}` table — nothing to import.");

            return self::SUCCESS;
        }

        if (! Schema::hasTable('dynamic_ui_tickets'))
        {
            $this->error('`dynamic_ui_tickets` does not exist yet — run `php artisan migrate` first.');

            return self::FAILURE;
        }

        [$pendingTickets, $pendingMessages] = $this->missing($tickets, $messages);
        $this->line("To copy: {$pendingTickets} ticket(s), {$pendingMessages} message(s).");

        if ($this->option('dry-run'))
        {
            return self::SUCCESS;
        }

        DB::transaction(fn () => $this->copy($config, $tickets, $messages));
        $this->info('Copied.');

        if (! $this->option('drop'))
        {
            $this->line('Legacy tables kept. Check the inbox, then re-run with --drop.');

            return self::SUCCESS;
        }

        [$missingTickets, $missingMessages] = $this->missing($tickets, $messages);

        if ($missingTickets || $missingMessages)
        {
            $this->error("Not dropping: {$missingTickets} ticket(s) and {$missingMessages} message(s) are missing from the package tables.");

            return self::FAILURE;
        }

        Schema::drop($messages);
        Schema::drop($tickets);
        $this->info("Verified and dropped `{$tickets}` / `{$messages}`.");

        return self::SUCCESS;
    }

    /** @return array{0: int, 1: int} legacy rows not yet in the package tables */
    private function missing(string $tickets, string $messages): array
    {
        return [
            DB::table($tickets)->whereNotIn('id', DB::table('dynamic_ui_tickets')->select('id'))->count(),
            Schema::hasTable($messages)
                ? DB::table($messages)->whereNotIn('id', DB::table('dynamic_ui_ticket_messages')->select('id'))->count()
                : 0,
        ];
    }

    private function copy(array $config, string $tickets, string $messages): void
    {
        $agentType = isset($config['agent_model']) ? (new $config['agent_model']())->getMorphClass() : null;
        $assigneeColumn = $config['assignee_column'] ?? 'assigned_admin_id';
        $hasAssignee = $agentType && Schema::hasColumn($tickets, $assigneeColumn);

        $related = [];
        foreach ((array) ($config['related'] ?? []) as $column => $class)
        {
            if (Schema::hasColumn($tickets, $column))
            {
                $related[$column] = (new $class())->getMorphClass();
            }
        }

        $passthrough = array_values(array_filter(self::PASSTHROUGH, fn ($c) => Schema::hasColumn($tickets, $c)));
        $portals = (array) ($config['portals'] ?? []);

        DB::table($tickets)
            ->whereNotIn('id', DB::table('dynamic_ui_tickets')->select('id'))
            ->orderBy('created_at')
            ->chunk(500, function ($rows) use ($agentType, $assigneeColumn, $hasAssignee, $related, $passthrough, $portals) {
                DB::table('dynamic_ui_tickets')->insertOrIgnore($rows->map(function ($t) use ($agentType, $assigneeColumn, $hasAssignee, $related, $passthrough, $portals) {
                    $kind = TicketParticipant::kind($t->ticketable_type);

                    $row = [
                        'id'              => $t->id,
                        'reference'       => Ticket::newReference(),
                        'ticketable_type' => $t->ticketable_type,
                        'ticketable_id'   => (string) $t->ticketable_id,
                        'portal'          => $portals[$kind] ?? $kind,
                        'subject'         => $t->subject,
                        'category'        => $t->category ?? 'other',
                        'priority'        => $t->priority ?? 'normal',
                        'status'          => $t->status ?? Ticket::STATUS_OPEN,
                        'related_type'    => null,
                        'related_id'      => null,
                        'assignee_type'   => $hasAssignee && $t->{$assigneeColumn} ? $agentType : null,
                        'assignee_id'     => $hasAssignee ? $t->{$assigneeColumn} : null,
                        'last_message_at' => $t->last_message_at ?? $t->updated_at,
                        'closed_at'       => in_array($t->status, Ticket::CLOSED_STATUSES, true) ? $t->updated_at : null,
                        'created_at'      => $t->created_at,
                        'updated_at'      => $t->updated_at,
                    ];

                    // The first legacy FK that is set names what the ticket is about.
                    foreach ($related as $column => $type)
                    {
                        if (! empty($t->{$column}))
                        {
                            $row['related_type'] = $type;
                            $row['related_id'] = (string) $t->{$column};
                            break;
                        }
                    }

                    foreach ($passthrough as $column)
                    {
                        $row[$column] = $t->{$column};
                    }

                    return $row;
                })->all());
            });

        if (Schema::hasTable($messages))
        {
            DB::table($messages)
                ->whereNotIn('id', DB::table('dynamic_ui_ticket_messages')->select('id'))
                ->orderBy('created_at')
                ->chunk(1000, function ($rows) use ($agentType) {
                    DB::table('dynamic_ui_ticket_messages')->insertOrIgnore($rows->map(fn ($m) => [
                        'id'          => $m->id,
                        'ticket_id'   => $m->ticket_id,
                        'sender_type' => $m->sender_type,
                        'sender_id'   => (string) $m->sender_id,
                        'side'        => $agentType && $m->sender_type === $agentType ? Ticket::SIDE_AGENT : Ticket::SIDE_OWNER,
                        'body'        => $m->body,
                        'is_internal' => false,
                        'created_at'  => $m->created_at,
                        'updated_at'  => $m->updated_at,
                    ])->all());
                });
        }

        // Whose turn it is, from each copied ticket's newest message.
        DB::table('dynamic_ui_tickets')->whereNull('last_reply_side')->select('id')->orderBy('id')->chunk(500, function ($rows) {
            foreach ($rows as $row)
            {
                $side = DB::table('dynamic_ui_ticket_messages')->where('ticket_id', $row->id)->orderByDesc('created_at')->value('side');

                if ($side)
                {
                    DB::table('dynamic_ui_tickets')->where('id', $row->id)->update(['last_reply_side' => $side]);
                }
            }
        });
    }
}
