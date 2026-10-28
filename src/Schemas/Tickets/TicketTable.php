<?php

namespace AriyaTech\DynamicUI\Schemas\Tickets;

use AriyaTech\DynamicUI\Models\Table\AllowedValuesSelectInput;
use AriyaTech\DynamicUI\Models\Table\DynamicTable;
use AriyaTech\DynamicUI\Models\Table\TableColumn;
use AriyaTech\DynamicUI\Support\Tickets\TicketOptions;
use AriyaTech\DynamicUI\Support\Tickets\TicketPortal;
use AriyaTech\DynamicUI\Support\Tickets\TicketSla;

/**
 * A portal's ticket table (§3): the agent inbox — every ticket, newest activity
 * first — or, on an OWNER portal, the owner's own tickets (no requester, assignee,
 * SLA or inline edits; the owner index answers the same §4 filter request).
 *
 * Priority and status are editable IN the table: triaging a queue means changing
 * exactly those two, and opening each ticket to do it is the whole cost. The
 * inline endpoint still whitelists the column server-side (TicketRules::inline).
 */
final class TicketTable
{
    public static function build(?TicketPortal $portal): DynamicTable
    {
        $subject = TableColumn::text('subject', trans('dynamic-ui::tickets.table.subject'));
        $reference = TableColumn::text('reference', trans('dynamic-ui::tickets.table.reference'));

        // The ticket's own text links to its thread — §3.1 `link`, which is what a
        // cell linking to the row's own detail page is for.
        if ($portal?->ticketLink)
        {
            $subject->link($portal->ticketLink);
            $reference->link($portal->ticketLink);
        }

        if ($portal && $portal->isOwner())
        {
            return self::ownerTable($portal, $reference, $subject);
        }

        $table = DynamicTable::make()->quickSearch()
            ->add($reference)
            ->add($subject)
            ->add(self::ownerColumn($portal))
            ->add(TableColumn::text('ticketable_type', trans('dynamic-ui::tickets.table.owner_type'))
                ->displayKey('owner_type_label')->notSearchable()->notSortable())
            ->add(TableColumn::select('category', AllowedValuesSelectInput::static(TicketOptions::selectOptions(TicketOptions::KIND_CATEGORY)), trans('dynamic-ui::tickets.table.category'))
                ->displayKey('category_label')->notSortable())
            ->add(TableColumn::select('priority', AllowedValuesSelectInput::static(TicketOptions::selectOptions(TicketOptions::KIND_PRIORITY)), trans('dynamic-ui::tickets.table.priority'))
                ->displayKey('priority_label')->notSortable()->editable()
                ->badgeColors(TicketOptions::priorityLabelColors()))
            ->add(TableColumn::select('status', AllowedValuesSelectInput::static(TicketOptions::selectOptions(TicketOptions::KIND_STATUS)), trans('dynamic-ui::tickets.table.status'))
                ->displayKey('status_label')->notSortable()->editable()
                ->badgeColors(TicketOptions::statusLabelColors()))
            ->add(TableColumn::text('assignee', trans('dynamic-ui::tickets.table.assignee'))
                ->displayKey('assignee_name')->notSearchable()->notSortable())
            ->add(TableColumn::date('last_message_at', trans('dynamic-ui::tickets.table.last_activity')));

        // Computed per row from the deadlines, so neither searchable nor sortable.
        if (TicketSla::enabled())
        {
            $table->add(TableColumn::text('sla', trans('dynamic-ui::tickets.table.sla'))
                ->displayKey('sla_label')->notSearchable()->notSortable()
                ->badgeColors(TicketSla::labelColors()));
        }

        if (config('dynamic-ui.tickets.csat.enabled', false))
        {
            $table->add(TableColumn::rating('csat_rating', trans('dynamic-ui::tickets.table.rating')));
        }

        $table->add(TableColumn::actions('actions', trans('dynamic-ui::tickets.table.actions')))
            ->defaultSort('last_message_at', 'desc');

        if ($portal)
        {
            $table->editableUrl($portal->route('inline'));
        }

        return $table;
    }

    /**
     * The requester: a link to their page, and — when the portal names an
     * `owner_search` endpoint — a filter on who raised it (`ticketable_id`).
     */
    private static function ownerColumn(?TicketPortal $portal): TableColumn
    {
        $url = $portal?->ownerSearchUrl();

        $column = $url
            ? TableColumn::select('ticketable_id', AllowedValuesSelectInput::table($url), trans('dynamic-ui::tickets.table.owner'))->notSortable()
            : TableColumn::text('owner', trans('dynamic-ui::tickets.table.owner'))->notSearchable()->notSortable();

        return $column->displayKey('owner_name')->hasAction();
    }

    private static function ownerTable(TicketPortal $portal, TableColumn $reference, TableColumn $subject): DynamicTable
    {
        $table = DynamicTable::make()->quickSearch()
            ->add($reference)
            ->add($subject)
            ->add(TableColumn::select('category', AllowedValuesSelectInput::static(TicketOptions::selectOptions(TicketOptions::KIND_CATEGORY)), trans('dynamic-ui::tickets.table.category'))
                ->displayKey('category_label')->notSortable())
            ->add(TableColumn::select('priority', AllowedValuesSelectInput::static(TicketOptions::selectOptions(TicketOptions::KIND_PRIORITY)), trans('dynamic-ui::tickets.table.priority'))
                ->displayKey('priority_label')->notSortable()->badgeColors(TicketOptions::priorityLabelColors()))
            ->add(TableColumn::select('status', AllowedValuesSelectInput::static(TicketOptions::selectOptions(TicketOptions::KIND_STATUS)), trans('dynamic-ui::tickets.table.status'))
                ->displayKey('status_label')->notSortable()->badgeColors(TicketOptions::statusLabelColors()))
            ->add(TableColumn::date('last_message_at', trans('dynamic-ui::tickets.table.last_activity')));

        if ($portal->ticketLink)
        {
            $table->add(TableColumn::actions('actions', trans('dynamic-ui::tickets.table.actions')));
        }

        return $table->defaultSort('last_message_at', 'desc');
    }
}
