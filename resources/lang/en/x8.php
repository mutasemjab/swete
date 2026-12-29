<?php

return [

    // ── Module ───────────────────────────────────────────────────────────────
    'module_name' => 'X8',
    'module_desc' => 'Approval queue for the required discount % on every tender-linked analysis item',

    // ── Sidebar ──────────────────────────────────────────────────────────────
    'section_x8'  => 'X8',
    'nav_x8_list' => 'X8 Items',

    // ── Index page ───────────────────────────────────────────────────────────
    'index_title'    => 'X8 Items',
    'index_subtitle' => 'Discount requests for selected analysis items',
    'no_items'        => 'No X8 records yet.',
    'col_number'      => 'X8 Number',
    'col_item_count'  => 'Items',
    'col_tender'      => 'Tender',
    'col_product'     => 'Product',
    'col_model'       => 'Model',
    'col_quantity'    => 'Quantity',
    'col_list_price'  => 'L.P',
    'col_cost_price'  => 'Cost Price',
    'col_required_discount' => 'Required Discount %',
    'col_status'      => 'Status',
    'filter_all'      => 'All',

    // ── Approval status ──────────────────────────────────────────────────────
    'status_pending'  => 'Pending',
    'status_approved' => 'Approved',
    'status_rejected' => 'Rejected',

    // ── Actions ──────────────────────────────────────────────────────────────
    'approve'          => 'Approve',
    'reject'           => 'Reject',
    'reject_new_discount_label' => 'Granted discount percentage',
    'reject_submit' => 'Reject and record discount',
    'item_approved'    => 'Item approved successfully.',
    'item_rejected' => 'Request rejected and granted discount recorded.',

    // ── Pending section on "Projects Under Review" ──────────────────────────
    'pending_section'  => 'Pending X8 Items',

    // ── Version history ──────────────────────────────────────────────────────
    'version_history'  => 'X8 Version History',

    'create' => 'Create X8 request',
    'select' => 'Select the required items',
    'attachment' => 'Item attachment',
    'attachment_name' => 'Attachment name',
    'not_requested' => 'Not requested',
    'stale' => 'The request changed. Reopen it before continuing.',
    'linked_item' => 'Remove the line from X8 before deleting or replacing it.',
    'selected' => 'Select at least one item from this analysis.',
];
