<?php

return [
    'title' => 'Support tickets',

    'statuses' => [
        'open'        => 'Open',
        'in_progress' => 'In progress',
        'resolved'    => 'Resolved',
        'closed'      => 'Closed',
    ],

    'priorities' => [
        'low'    => 'Low',
        'normal' => 'Normal',
        'high'   => 'High',
        'urgent' => 'Urgent',
    ],

    // Labels for the categories a host is likely to configure. A configured
    // category with no entry here falls back to a headline of its key.
    'categories' => [
        'general'   => 'General',
        'account'   => 'Account',
        'payment'   => 'Payment',
        'billing'   => 'Billing',
        'technical' => 'Technical issue',
        'order'     => 'Order problem',
        'delivery'  => 'Delivery',
        'feedback'  => 'Feedback',
        'other'     => 'Other',
    ],

    // Who raised a ticket, keyed by the snake-cased model name.
    'owners' => [
        'customer' => 'Customer',
        'driver'   => 'Driver',
        'user'     => 'User',
        'admin'    => 'Admin',
        'vendor'   => 'Vendor',
        'store'    => 'Store',
        'merchant' => 'Merchant',
    ],

    // What a ticket can be about, keyed like `dynamic-ui.tickets.related`.
    'related' => [
        'order'   => 'Order',
        'booking' => 'Booking',
        'product' => 'Product',
        'store'   => 'Store',
    ],

    'table' => [
        'reference'     => 'Ticket #',
        'subject'       => 'Subject',
        'owner'         => 'Requester',
        'owner_type'    => 'Type',
        'category'      => 'Category',
        'priority'      => 'Priority',
        'status'        => 'Status',
        'assignee'      => 'Assigned to',
        'last_activity' => 'Last activity',
        'actions'       => 'Actions',
    ],

    'api' => [
        'created'            => 'Your ticket has been created.',
        'reply_sent'         => 'Your reply has been sent.',
        'closed'             => 'The ticket has been closed.',
        'updated'            => 'Ticket updated.',
        'deleted'            => 'Ticket deleted.',
        'not_found'          => 'Ticket not found.',
        'related_not_found'  => 'That record could not be found.',
        'assignee_not_found' => 'That agent could not be found.',
    ],
];
