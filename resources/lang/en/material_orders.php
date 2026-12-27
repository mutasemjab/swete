<?php

return [

    'module_name' => 'Material Order Tickets',
    'module_desc' => 'Ask for a material or item you need — with an optional photo — and get a supplier quote turned into a purchase order.',
    'section_tickets' => 'Tickets',
    'nav_tickets'      => 'My Tickets',
    'nav_new_ticket'   => 'New Ticket',

    'tickets_list_title' => 'Material Order Tickets',
    'ticket_status_open'      => 'Open',
    'ticket_status_converted' => 'Converted to Purchase Order',
    'ticket_status_cancelled' => 'Cancelled',
    'ticket_filter_status'    => 'Status',
    'ticket_requester'        => 'Requested By',
    'ticket_number'           => 'Ticket #',
    'ticket_date'             => 'Date',
    'no_tickets'              => 'No tickets yet.',

    'add_ticket_title'    => 'New Material Order Ticket',
    'add_ticket_subtitle' => 'Describe what you need, attach a photo, or add specific items — any one of these is enough.',
    'ticket_description'  => 'Description',
    'ticket_description_hint' => 'E.g. "Need a replacement fan motor for the rooftop unit at Customer X" — can be left blank if a photo or items below say it instead.',
    'ticket_project' => 'Project',
    'ticket_project_hint' => 'Optional — link this request to a project so its materials are attributed to it.',
    'ticket_photo'        => 'Photo (optional)',
    'ticket_items'        => 'Specific Items (optional)',
    'ticket_add_item'     => 'Add Item',
    'ticket_item_material'  => 'Material',
    'ticket_item_quantity'  => 'Quantity',
    'ticket_item_note'      => 'Note',
    'ticket_visible_to'   => 'Also Share With',
    'ticket_visible_to_hint' => 'Anyone with warehouse access can already see every ticket. Choose specific coworkers to let them see this one too.',
    'ticket_needs_content'  => 'Add a description, a photo, or at least one item.',
    'ticket_added'          => 'Ticket submitted successfully.',

    'ticket_requested_by_on' => 'Requested by :user on :date',
    'ticket_no_items'        => 'No specific items listed.',
    'ticket_photo_title'     => 'Attached Photo',
    'ticket_shared_with'     => 'Also Shared With',
    'ticket_converted_hint'  => 'This ticket was converted into Purchase Order :number.',

    'quotes_title'       => 'Supplier Quotes',
    'quote_supplier'      => 'Supplier',
    'quote_amount'        => 'Amount',
    'quote_file'          => 'Attached File (optional)',
    'quote_note'          => 'Note',
    'quote_add'           => 'Add Quote',
    'quote_added'         => 'Quote added successfully.',
    'quote_no_quotes'     => 'No supplier quotes logged yet.',
    'quote_convert_to_po' => 'Convert to Purchase Order',
    'quote_added_by_on'   => 'Logged by :user on :date',

    'converting_from_ticket' => 'Creating this Purchase Order from Material Order Ticket :number.',
    'quoted_amount'          => "the supplier's quoted amount was :amount",

];
