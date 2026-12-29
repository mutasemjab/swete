<?php

/**
 * ERP Modules Configuration
 *
 * To add a new module:
 *  1. Add an entry here with its icon, color, route, permission, and sections.
 *     Use translation keys for 'name' and 'description' (e.g. 'settings.module_name').
 *  2. Create app/Http/Controllers/{Module}/{Module}Controller.php
 *     extending ModuleController with protected string $module = 'key'.
 *  3. Add routes to routes/web.php under the auth middleware group, each gated
 *     by a 'permission:{module}.{action}' middleware — see [[feedback_permissions_per_section]].
 *  4. Create views in resources/views/{module}/.
 *  5. Create resources/lang/ar/{module}.php and resources/lang/en/{module}.php.
 *  6. Add the matching permission string(s) to database/seeders/PermissionSeeder.php.
 *
 * Every module entry and every nav item below carries a 'permission' key — the
 * exact permission string that gates its route in routes/web.php. DashboardController
 * filters module cards by it and layouts/app.blade.php's sidebar filters nav items by
 * it, so a user only ever sees a link to a page they're actually allowed to open.
 */

return [

    // ──────────────────────────────────────────────────────────────────────────
    // ACCOUNTING MODULE  ← invoices only; customers/suppliers moved to 'clients'
    // ──────────────────────────────────────────────────────────────────────────
    'accounting' => [
        'name'        => 'accounting.module_name',
        'description' => 'accounting.module_desc',
        'icon'        => 'coins',
        'color'       => 'blue',
        'route'       => 'accounting.invoices.index',
        'permission'  => 'accounting.view',
        'gradient'    => 'from-blue-500 to-blue-700',
        'sections'    => [
            [
                'label' => 'accounting.section_operations',
                'items' => [
                    ['label' => 'accounting.nav_invoices',   'route' => 'accounting.invoices.index', 'icon' => 'file-invoice-dollar', 'permission' => 'accounting.view'],
                ],
            ],
            [
                'label' => 'accounting.section_management',
                'items' => [
                    ['label' => 'accounting.nav_invoice_types', 'route' => 'accounting.invoice-types.index', 'icon' => 'tags', 'permission' => 'accounting.view'],
                ],
            ],
            [
                'label' => 'accounting.section_reports',
                'items' => [
                    ['label' => 'accounting.nav_balance', 'route' => '#', 'icon' => 'scale-balanced', 'permission' => 'accounting.view'],
                ],
            ],
        ],
    ],

    // ──────────────────────────────────────────────────────────────────────────
    // CLIENTS MODULE  ← customers, suppliers and their groups (moved out of accounting)
    // ──────────────────────────────────────────────────────────────────────────
    // Customers and Suppliers used to share one "Clients" module — split into two separate
    // top-level modules per the user's request, while deliberately keeping every underlying
    // route name/permission string (still 'accounting.customers.*'/'clients.*') unchanged, since
    // this is purely a navigation/sidebar reorganization, not a routing or permissions change.
    'customers' => [
        'name'        => 'clients.customers_module_name',
        'description' => 'clients.customers_module_desc',
        'icon'        => 'address-book',
        'color'       => 'violet',
        'route'       => 'accounting.customers.index',
        'permission'  => 'clients.view',
        'gradient'    => 'from-violet-500 to-violet-700',
        'sections'    => [
            [
                'label' => 'clients.section_customers',
                'items' => [
                    ['label' => 'clients.nav_customers',       'route' => 'accounting.customers.index',       'icon' => 'address-book', 'permission' => 'clients.view'],
                    ['label' => 'clients.nav_customer_groups', 'route' => 'accounting.customer-groups.index', 'icon' => 'sitemap',      'permission' => 'clients.view'],
                ],
            ],
            [
                'label' => 'clients.section_settings',
                'items' => [
                    ['label' => 'clients.nav_customer_extra_fields', 'route' => 'client-extra-fields.customers', 'icon' => 'sliders', 'permission' => 'clients.extra_fields.view'],
                ],
            ],
        ],
    ],

    'suppliers' => [
        'name'        => 'clients.suppliers_module_name',
        'description' => 'clients.suppliers_module_desc',
        'icon'        => 'truck',
        'color'       => 'orange',
        'route'       => 'accounting.suppliers.index',
        'permission'  => 'clients.view',
        'gradient'    => 'from-orange-500 to-orange-700',
        'sections'    => [
            [
                'label' => 'clients.section_suppliers',
                'items' => [
                    ['label' => 'clients.nav_suppliers',       'route' => 'accounting.suppliers.index',       'icon' => 'truck',   'permission' => 'clients.view'],
                    ['label' => 'clients.nav_supplier_groups', 'route' => 'accounting.supplier-groups.index', 'icon' => 'sitemap', 'permission' => 'clients.view'],
                ],
            ],
            [
                'label' => 'clients.section_settings',
                'items' => [
                    ['label' => 'clients.nav_supplier_extra_fields', 'route' => 'client-extra-fields.suppliers', 'icon' => 'sliders', 'permission' => 'clients.extra_fields.view'],
                ],
            ],
        ],
    ],

    // ──────────────────────────────────────────────────────────────────────────
    // WAREHOUSE MODULE
    // ──────────────────────────────────────────────────────────────────────────
    'warehouse' => [
        'name'        => 'warehouse.module_name',
        'description' => 'warehouse.module_desc',
        'icon'        => 'cubes',
        'color'       => 'emerald',
        'route'       => 'warehouse.materials.index',
        'permission'  => 'warehouse.view',
        'gradient'    => 'from-emerald-500 to-emerald-700',
        'sections'    => [
            [
                'label' => 'warehouse.section_operations',
                'items' => [
                    ['label' => 'warehouse.nav_stock_in',          'route' => 'warehouse.vouchers.index',         'icon' => 'box-open',        'params' => ['type' => 'receipt'], 'permission' => 'warehouse.view'],
                    ['label' => 'warehouse.nav_stock_out',         'route' => 'warehouse.vouchers.index',         'icon' => 'arrow-up-from-bracket', 'params' => ['type' => 'issue'], 'permission' => 'warehouse.view'],
                    ['label' => 'warehouse.nav_transfer',          'route' => 'warehouse.vouchers.index',         'icon' => 'right-left',      'params' => ['type' => 'transfer'], 'permission' => 'warehouse.view'],
                    ['label' => 'warehouse.nav_stocktake_voucher', 'route' => 'warehouse.vouchers.index',         'icon' => 'clipboard-check', 'params' => ['type' => 'stocktake'], 'permission' => 'warehouse.view'],
                ],
            ],
            [
                'label' => 'warehouse.section_purchasing',
                'items' => [
                    ['label' => 'warehouse.nav_purchase_orders',   'route' => 'purchase-orders.index',   'icon' => 'file-signature', 'permission' => 'warehouse.view'],
                    ['label' => 'warehouse.nav_purchase_invoices', 'route' => 'purchase-invoices.index', 'icon' => 'file-invoice-dollar', 'permission' => 'warehouse.view'],
                    ['label' => 'warehouse.nav_purchase_return_invoices', 'route' => 'purchase-return-invoices.index', 'icon' => 'rotate-left', 'permission' => 'warehouse.view'],
                ],
            ],
            [
                'label' => 'warehouse.section_management',
                'items' => [
                    ['label' => 'warehouse.nav_materials',   'route' => 'warehouse.materials.index',   'icon' => 'cube',      'permission' => 'warehouse.view'],
                    ['label' => 'warehouse.nav_draft_materials', 'route' => 'warehouse.materials.drafts', 'icon' => 'hourglass-half', 'permission' => 'warehouse.view'],
                    ['label' => 'warehouse.nav_categories',  'route' => 'warehouse.categories.index',  'icon' => 'layer-group', 'permission' => 'warehouse.view'],
                    ['label' => 'warehouse.nav_units',       'route' => 'warehouse.units.index',       'icon' => 'ruler',     'permission' => 'warehouse.view'],
                    ['label' => 'warehouse.nav_warehouses',  'route' => 'warehouse.warehouses.index',  'icon' => 'warehouse', 'permission' => 'warehouse.view'],
                ],
            ],
            [
                'label' => 'warehouse.section_reports',
                'items' => [
                    ['label' => 'warehouse.nav_material_report',  'route' => 'warehouse.reports.materials',  'icon' => 'chart-column',    'permission' => 'warehouse.reports.view'],
                    ['label' => 'warehouse.nav_stocktake_report', 'route' => 'warehouse.reports.stocktake',  'icon' => 'clipboard-check', 'permission' => 'warehouse.reports.view'],
                ],
            ],
        ],
    ],

    // ──────────────────────────────────────────────────────────────────────────
    // TENDERS MODULE  ← price quotes, projects, and analyses moved to own modules
    // ──────────────────────────────────────────────────────────────────────────
    'tenders' => [
        'name'        => 'tenders.module_name',
        'description' => 'tenders.module_desc',
        'icon'        => 'gavel',
        'color'       => 'orange',
        'route'       => 'tenders.index',
        'permission'  => 'tenders.view',
        'gradient'    => 'from-orange-500 to-orange-700',
        'sections'    => [
            [
                'label' => 'tenders.section_management',
                'items' => [
                    ['label' => 'tenders.nav_list', 'route' => 'tenders.index',  'icon' => 'list', 'permission' => 'tenders.view'],
                    ['label' => 'tenders.nav_add',  'route' => 'tenders.create', 'icon' => 'plus', 'permission' => 'tenders.create'],
                ],
            ],
            [
                'label' => 'tenders.section_settings',
                'items' => [
                    ['label' => 'tenders.nav_statuses',            'route' => 'tender-statuses.index',    'icon' => 'list-check',    'permission' => 'tenders.view'],
                    ['label' => 'tenders.nav_quote_supply_scopes', 'route' => 'quote-supply-scopes.index', 'icon' => 'boxes-stacked', 'permission' => 'tenders.view'],
                    ['label' => 'tenders.nav_quote_delivery_terms','route' => 'quote-delivery-terms.index','icon' => 'truck-fast',    'permission' => 'tenders.view'],
                    ['label' => 'tenders.nav_extra_fields',        'route' => 'client-extra-fields.tenders','icon' => 'sliders',      'permission' => 'clients.extra_fields.view'],
                ],
            ],
        ],
    ],

    // ──────────────────────────────────────────────────────────────────────────
    // QUOTATIONS MODULE  ← standalone module, formerly inside tenders & maintenance
    // ──────────────────────────────────────────────────────────────────────────
    'quotations' => [
        'name'        => 'quotations.module_name',
        'description' => 'quotations.module_desc',
        'icon'        => 'file-invoice',
        'color'       => 'amber',
        'route'       => 'price-quotes.index',
        'permission'  => 'quotations.view',
        'gradient'    => 'from-amber-500 to-amber-700',
        'sections'    => [
            [
                'label' => 'quotations.section_quotes',
                'items' => [
                    ['label' => 'quotations.nav_list', 'route' => 'price-quotes.index',  'icon' => 'file-invoice', 'permission' => 'quotations.view'],
                    ['label' => 'quotations.nav_add',  'route' => 'price-quotes.create', 'icon' => 'plus',         'permission' => 'quotations.price_quotes.create'],
                ],
            ],
        ],
    ],

    // ──────────────────────────────────────────────────────────────────────────
    // CIAT DISCOUNTS MODULE  ← split out of the former combined "Analyses" module
    // ──────────────────────────────────────────────────────────────────────────
    'ciat_discounts' => [
        'name'        => 'analyses.ciat_discounts_module_name',
        'description' => 'analyses.ciat_discounts_module_desc',
        'icon'        => 'percent',
        'color'       => 'cyan',
        'route'       => 'ciat-discounts.index',
        'permission'  => 'analyses.view',
        'gradient'    => 'from-cyan-500 to-cyan-700',
        'sections'    => [
            [
                'label' => 'tenders.section_ciat_discounts',
                'items' => [
                    ['label' => 'tenders.nav_ciat_discounts_list', 'route' => 'ciat-discounts.index',  'icon' => 'percent', 'permission' => 'analyses.view'],
                    ['label' => 'tenders.nav_ciat_discounts_add',  'route' => 'ciat-discounts.create', 'icon' => 'plus',    'permission' => 'analyses.ciat_discounts.create'],
                ],
            ],
        ],
    ],

    // ──────────────────────────────────────────────────────────────────────────
    // PRICE ANALYSES MODULE  ← split out of the former combined "Analyses" module
    // ──────────────────────────────────────────────────────────────────────────
    'price_analyses' => [
        'name'        => 'analyses.price_analyses_module_name',
        'description' => 'analyses.price_analyses_module_desc',
        'icon'        => 'chart-line',
        'color'       => 'cyan',
        'route'       => 'price-analyses.index',
        'permission'  => 'analyses.view',
        'gradient'    => 'from-cyan-500 to-cyan-700',
        'sections'    => [
            [
                'label' => 'tenders.section_price_analysis',
                'items' => [
                    ['label' => 'tenders.nav_price_analyses_list', 'route' => 'price-analyses.index',  'icon' => 'chart-line', 'permission' => 'analyses.view'],
                    ['label' => 'analyses.notes', 'route' => 'analysis-notes.index', 'icon' => 'list-ol', 'permission' => 'analyses.view'],
                    ['label' => 'tenders.nav_price_analyses_add',  'route' => 'price-analyses.create', 'icon' => 'plus',       'permission' => 'analyses.price_analyses.create'],
                ],
            ],
        ],
    ],

    // ──────────────────────────────────────────────────────────────────────────
    // PROJECTS MODULE  ← standalone module, formerly inside tenders
    // ──────────────────────────────────────────────────────────────────────────
    'projects' => [
        'name'        => 'projects.module_name',
        'description' => 'projects.module_desc',
        'icon'        => 'diagram-project',
        'color'       => 'indigo',
        'route'       => 'projects.index',
        'permission'  => 'projects.view',
        'gradient'    => 'from-indigo-500 to-indigo-700',
        'sections'    => [
            [
                'label' => 'projects.section_projects',
                'items' => [
                    ['label' => 'projects.nav_list', 'route' => 'projects.index', 'icon' => 'diagram-project', 'permission' => 'projects.view'],
                ],
            ],
            [
                'label' => 'material_orders.module_name',
                'items' => [
                    ['label' => 'material_orders.tickets_list_title', 'route' => 'material-order-tickets.index',  'icon' => 'bell', 'permission' => 'tenders.view'],
                    ['label' => 'material_orders.project_request',  'route' => 'purchase-request-reminders.create', 'icon' => 'plus', 'permission' => 'tenders.purchase_request_reminders.create'],
                ],
            ],
        ],
    ],

    // ──────────────────────────────────────────────────────────────────────────
    // PROJECTS UNDER REVIEW MODULE  ← new module: tenders land here before approval
    // ──────────────────────────────────────────────────────────────────────────
    'projects_under_review' => [
        'name'        => 'projects.under_review_module_name',
        'description' => 'projects.under_review_module_desc',
        'icon'        => 'hourglass-half',
        'color'       => 'amber',
        'route'       => 'project-reviews.index',
        'permission'  => 'projects_under_review.view',
        'gradient'    => 'from-amber-500 to-amber-700',
        'sections'    => [
            [
                'label' => 'projects.section_under_review',
                'items' => [
                    ['label' => 'projects.nav_under_review_list', 'route' => 'project-reviews.index', 'icon' => 'hourglass-half', 'permission' => 'projects_under_review.view'],
                ],
            ],
        ],
    ],

    // ──────────────────────────────────────────────────────────────────────────
    // X8 MODULE  ← new module: global approval queue for every tender-linked analysis item
    // ──────────────────────────────────────────────────────────────────────────
    'x8' => [
        'name'        => 'x8.module_name',
        'description' => 'x8.module_desc',
        'icon'        => 'square-check',
        'color'       => 'fuchsia',
        'route'       => 'x8.index',
        'permission'  => 'x8.view',
        'gradient'    => 'from-fuchsia-500 to-fuchsia-700',
        'sections'    => [
            [
                'label' => 'x8.section_x8',
                'items' => [
                    ['label' => 'x8.nav_x8_list', 'route' => 'x8.index', 'icon' => 'square-check', 'permission' => 'x8.view'],
                ],
            ],
        ],
    ],

    // ──────────────────────────────────────────────────────────────────────────
    // SPLIT UNIT MODULE  ← new module, separate quotations for split AC units
    // ──────────────────────────────────────────────────────────────────────────
    'split_units' => [
        'name'        => 'split_units.module_name',
        'description' => 'split_units.module_desc',
        'icon'        => 'snowflake',
        'color'       => 'sky',
        'route'       => 'split-units.index',
        'permission'  => 'split_units.view',
        'gradient'    => 'from-sky-500 to-sky-700',
        'sections'    => [
            [
                'label' => 'split_units.section_quotes',
                'items' => [
                    ['label' => 'split_units.nav_list', 'route' => 'split-units.index',  'icon' => 'file-invoice', 'permission' => 'split_units.view'],
                    ['label' => 'split_units.nav_add',  'route' => 'split-units.create', 'icon' => 'plus',         'permission' => 'split_units.create'],
                ],
            ],
        ],
    ],

    // ──────────────────────────────────────────────────────────────────────────
    // AGREEMENTS MODULE  ← new standalone module: a customer-or-supplier agreement (PDF + note)
    // ──────────────────────────────────────────────────────────────────────────
    'agreements' => [
        'name'        => 'agreements.module_name',
        'description' => 'agreements.module_desc',
        'icon'        => 'file-signature',
        'color'       => 'rose',
        'route'       => 'agreements.index',
        'permission'  => 'agreements.view',
        'gradient'    => 'from-rose-500 to-rose-700',
        'sections'    => [
            [
                'label' => 'agreements.section_agreements',
                'items' => [
                    ['label' => 'agreements.nav_list', 'route' => 'agreements.index',  'icon' => 'file-signature', 'permission' => 'agreements.view'],
                    ['label' => 'agreements.nav_add',  'route' => 'agreements.create', 'icon' => 'plus',           'permission' => 'agreements.create'],
                ],
            ],
        ],
    ],

    // ──────────────────────────────────────────────────────────────────────────
    // EXTERNAL PURCHASES MODULE
    // ──────────────────────────────────────────────────────────────────────────
    'external_purchases' => [
        'name'        => 'external_purchases.module_name',
        'description' => 'external_purchases.module_desc',
        'icon'        => 'truck-ramp-box',
        'color'       => 'cyan',
        'route'       => 'purchase-requests.index',
        'permission'  => 'external_purchases.view',
        'gradient'    => 'from-cyan-500 to-cyan-700',
        'sections'    => [
            [
                'label' => 'external_purchases.section_purchase_requests',
                'items' => [
                    ['label' => 'external_purchases.nav_requests_list', 'route' => 'purchase-requests.index',  'icon' => 'list', 'permission' => 'external_purchases.view'],
                    ['label' => 'external_purchases.nav_requests_add',  'route' => 'purchase-requests.create', 'icon' => 'plus', 'permission' => 'external_purchases.purchase_requests.create'],
                ],
            ],
            [
                'label' => 'external_purchases.section_shipments',
                'items' => [
                    ['label' => 'external_purchases.nav_shipments_list', 'route' => 'shipments.index',  'icon' => 'anchor', 'permission' => 'external_purchases.view'],
                    ['label' => 'external_purchases.nav_shipments_add',  'route' => 'shipments.create', 'icon' => 'plus',   'permission' => 'external_purchases.shipments.create'],
                ],
            ],
            [
                'label' => 'external_purchases.section_shipping_companies',
                'items' => [
                    ['label' => 'external_purchases.nav_shipping_companies_list', 'route' => 'shipping-companies.index',  'icon' => 'ship', 'permission' => 'external_purchases.view'],
                    ['label' => 'external_purchases.nav_shipping_companies_add',  'route' => 'shipping-companies.create', 'icon' => 'plus', 'permission' => 'external_purchases.shipping_companies.create'],
                ],
            ],
            [
                'label' => 'external_purchases.section_vendor_email_template',
                'items' => [
                    ['label' => 'external_purchases.nav_vendor_email_template', 'route' => 'vendor-email-template.index', 'icon' => 'envelope-open-text', 'permission' => 'external_purchases.vendor_email_template.edit'],
                ],
            ],
        ],
    ],

    // ──────────────────────────────────────────────────────────────────────────
    // CRM MODULE
    // ──────────────────────────────────────────────────────────────────────────
    'crm' => [
        'name'        => 'crm.module_name',
        'description' => 'crm.module_desc',
        'icon'        => 'handshake',
        'color'       => 'rose',
        'route'       => 'appointments.index',
        'permission'  => 'crm.view',
        'gradient'    => 'from-rose-500 to-rose-700',
        'sections'    => [
            [
                'label' => 'crm.section_appointments',
                'items' => [
                    ['label' => 'crm.nav_appointments_list', 'route' => 'appointments.index',  'icon' => 'calendar-days', 'permission' => 'crm.view'],
                    ['label' => 'crm.nav_appointments_add',  'route' => 'appointments.create', 'icon' => 'plus',          'permission' => 'crm.appointments.create'],
                ],
            ],
            [
                'label' => 'crm.section_settings',
                'items' => [
                    ['label' => 'crm.nav_appointment_types', 'route' => 'appointment-types.index', 'icon' => 'tags', 'permission' => 'crm.view'],
                ],
            ],
        ],
    ],

    // ──────────────────────────────────────────────────────────────────────────
    // EQUIPMENT MODULE  ← new standalone module: Category > Subtype > Manufacturer > Model > Unit
    // ──────────────────────────────────────────────────────────────────────────
    'equipment' => [
        'name'        => 'equipment.module_name',
        'description' => 'equipment.module_desc',
        'icon'        => 'fan',
        'color'       => 'cyan',
        'route'       => 'equipment-units.index',
        'permission'  => 'equipment.view',
        'gradient'    => 'from-cyan-500 to-cyan-700',
        'sections'    => [
            [
                'label' => 'equipment.section_units',
                'items' => [
                    ['label' => 'equipment.nav_units_list', 'route' => 'equipment-units.index',  'icon' => 'server', 'permission' => 'equipment.view'],
                    ['label' => 'equipment.nav_units_add',  'route' => 'equipment-units.create', 'icon' => 'plus',   'permission' => 'equipment.units.create'],
                ],
            ],
            [
                'label' => 'equipment.section_catalog',
                'items' => [
                    ['label' => 'equipment.nav_categories',    'route' => 'equipment-categories.index',    'icon' => 'layer-group', 'permission' => 'equipment.view'],
                    ['label' => 'equipment.nav_subtypes',      'route' => 'equipment-subtypes.index',      'icon' => 'sitemap',     'permission' => 'equipment.view'],
                    ['label' => 'equipment.nav_manufacturers', 'route' => 'equipment-manufacturers.index', 'icon' => 'industry',    'permission' => 'equipment.view'],
                    ['label' => 'equipment.nav_models',        'route' => 'equipment-models.index',        'icon' => 'microchip',   'permission' => 'equipment.view'],
                ],
            ],
            [
                'label' => 'equipment.section_documents',
                'items' => [
                    ['label' => 'equipment.nav_documents_list', 'route' => 'documents.index',      'icon' => 'file-lines', 'permission' => 'equipment.view'],
                    ['label' => 'equipment.nav_documents_add',  'route' => 'documents.create',     'icon' => 'plus',       'permission' => 'equipment.documents.upload'],
                    ['label' => 'equipment.nav_document_types', 'route' => 'document-types.index', 'icon' => 'tags',       'permission' => 'equipment.view'],
                ],
            ],
            [
                'label' => 'equipment.section_reading_limits',
                'items' => [
                    ['label' => 'equipment.nav_pt_points',            'route' => 'refrigerant-pt-points.index', 'icon' => 'table',       'permission' => 'equipment.view'],
                ],
            ],
            [
                'label' => 'equipment.section_alarms',
                'items' => [
                    ['label' => 'equipment.nav_alarm_lookup',     'route' => 'alarm-lookup.index',     'icon' => 'triangle-exclamation', 'permission' => 'equipment.view'],
                    ['label' => 'equipment.nav_alarm_codes',      'route' => 'alarm-codes.index',      'icon' => 'list',                 'permission' => 'equipment.view'],
                    ['label' => 'equipment.nav_control_systems',  'route' => 'control-systems.index',  'icon' => 'microchip',            'permission' => 'equipment.view'],
                ],
            ],
        ],
    ],

    // ──────────────────────────────────────────────────────────────────────────
    // MAINTENANCE MODULE  ← price quotes removed (now in standalone quotations module)
    // ──────────────────────────────────────────────────────────────────────────
    'maintenance' => [
        'name'        => 'maintenance.module_name',
        'description' => 'maintenance.module_desc',
        'icon'        => 'screwdriver-wrench',
        'color'       => 'teal',
        'route'       => 'maintenance-reports.index',
        'permission'  => 'maintenance.view',
        'gradient'    => 'from-teal-500 to-teal-700',
        'sections'    => [
            [
                'label' => 'maintenance.section_reports_visits',
                'items' => [
                    ['label' => 'maintenance.nav_requests_inbox', 'route' => 'maintenance-requests.index',    'icon' => 'bell',  'permission' => 'maintenance.requests.manage'],
                    ['label' => 'maintenance.nav_calendar',       'route' => 'maintenance-calendar.index',    'icon' => 'calendar-days', 'permission' => 'maintenance.view'],
                    ['label' => 'maintenance.nav_visits_list',    'route' => 'maintenance-visits.index',      'icon' => 'route', 'permission' => 'maintenance.visits.manage'],
                    ['label' => 'maintenance.nav_reports_list',   'route' => 'maintenance-reports.index',  'icon' => 'clipboard-list',  'permission' => 'maintenance.view'],
                    ['label' => 'maintenance.nav_reports_add',    'route' => 'maintenance-reports.create', 'icon' => 'plus',            'permission' => 'maintenance.reports.create'],
                    ['label' => 'maintenance.nav_reports_search', 'route' => 'maintenance-reports.search', 'icon' => 'magnifying-glass','permission' => 'maintenance.view'],
                    ['label' => 'superheat.title', 'route' => 'superheat-calculator.index', 'icon' => 'calculator', 'permission' => 'maintenance.view'],
                    ['label' => 'maintenance.nav_report_templates','route' => 'report-templates.index',    'icon' => 'sliders',         'permission' => 'maintenance.view'],
                    ['label' => 'maintenance.nav_performance_report','route' => 'maintenance-performance-report.index', 'icon' => 'chart-column', 'permission' => 'maintenance.performance_report.view'],
                    ['label' => 'maintenance.nav_visit_types',    'route' => 'maintenance-visit-types.index', 'icon' => 'tags',  'permission' => 'maintenance.view'],
                    ['label' => 'maintenance.imported_visits', 'route' => 'maintenance-imported-visits.index', 'icon' => 'clock-rotate-left', 'permission' => 'maintenance.view'],
                ],
            ],
            [
                'label' => 'maintenance.section_contracts',
                'items' => [
                    ['label' => 'maintenance.nav_contracts_list',  'route' => 'maintenance-contracts.index',  'icon' => 'file-contract',      'permission' => 'maintenance.view'],
                    ['label' => 'maintenance.nav_contracts_add',   'route' => 'maintenance-contracts.create', 'icon' => 'plus',               'permission' => 'maintenance.contracts.create'],
                    ['label' => 'maintenance.nav_contract_payments','route' => 'contract-payments.index',     'icon' => 'money-check-dollar',  'permission' => 'maintenance.view'],
                    ['label' => 'maintenance.nav_contract_scheduled_visits','route' => 'contract-scheduled-visits.index','icon' => 'calendar-days','permission' => 'maintenance.view'],
                ],
            ],
            [
                'label' => 'maintenance.section_device_passwords',
                'items' => [
                    ['label' => 'maintenance.nav_device_passwords', 'route' => 'maintenance-device-passwords.index', 'icon' => 'key', 'permission' => 'maintenance.view'],
                ],
            ],
            [
                'label' => 'maintenance.section_service_calls',
                'items' => [
                    ['label' => 'maintenance.nav_service_calls', 'route' => '#', 'icon' => 'screwdriver-wrench', 'permission' => 'maintenance.view'],
                ],
            ],
        ],
    ],

    // ──────────────────────────────────────────────────────────────────────────
    // SETTINGS MODULE  ← fully implemented
    // ──────────────────────────────────────────────────────────────────────────
    'settings' => [
        'name'        => 'settings.module_name',
        'description' => 'settings.module_desc',
        'icon'        => 'sliders',
        'color'       => 'slate',
        'route'       => 'settings.users.index',
        'permission'  => 'settings.users.view',
        'gradient'    => 'from-slate-600 to-slate-800',
        'sections'    => [
            [
                'label' => 'settings.section_management',
                'items' => [
                    ['label' => 'settings.nav_users',        'route' => 'settings.users.index',       'icon' => 'users',         'permission' => 'settings.users.view'],
                    ['label' => 'settings.nav_add_user',     'route' => 'settings.users.create',      'icon' => 'user-plus',     'permission' => 'settings.users.create'],
                    ['label' => 'settings.nav_roles',        'route' => 'settings.roles.index',       'icon' => 'shield-halved', 'permission' => 'settings.roles.view'],
                    ['label' => 'settings.nav_permissions',  'route' => 'settings.permissions.index', 'icon' => 'key',           'permission' => 'settings.permissions.view'],
                ],
            ],
            [
                'label' => 'settings.section_master_data',
                'items' => [
                    ['label' => 'settings.nav_branches',     'route' => 'settings.branches.index',    'icon' => 'code-branch',      'permission' => 'settings.branches.view'],
                    ['label' => 'settings.nav_currencies',   'route' => 'settings.currencies.index',  'icon' => 'coins',             'permission' => 'settings.currencies.view'],
                    ['label' => 'settings.nav_countries',    'route' => 'settings.countries.index',   'icon' => 'earth-americas',    'permission' => 'settings.countries.view'],
                    ['label' => 'settings.nav_governorates', 'route' => 'settings.governorates.index','icon' => 'map-location-dot',  'permission' => 'settings.governorates.view'],
                    ['label' => 'settings.nav_sales_representatives', 'route' => 'settings.sales-representatives.index', 'icon' => 'user-tie', 'permission' => 'settings.sales_representatives.view'],
                    ['label' => 'settings.nav_quote_discount_limit', 'route' => 'settings.quote-discount-limit.index', 'icon' => 'percent', 'permission' => 'settings.quote_discount_limit.edit'],
                ],
            ],
            [
                'label' => 'settings.section_access',
                'items' => [
                    ['label' => 'settings.nav_activity_log',   'route' => 'settings.activity-log.index',   'icon' => 'clock-rotate-left', 'permission' => 'settings.activity_log.view'],
                    ['label' => 'settings.nav_approval_rules', 'route' => 'settings.approval-rules.index', 'icon' => 'user-shield',       'permission' => 'settings.approval_rules.view'],
                    ['label' => 'settings.nav_purchase_request_approvers', 'route' => 'settings.purchase-request-approvers.index', 'icon' => 'user-check', 'permission' => 'settings.purchase_request_approvers.edit'],
                    ['label' => 'settings.nav_purchase_request_reminder_recipients', 'route' => 'settings.purchase-request-reminder-recipients.index', 'icon' => 'bell', 'permission' => 'settings.purchase_request_reminder_recipients.edit'],
                    ['label' => 'settings.nav_maintenance_report_material_approvers', 'route' => 'settings.maintenance-report-material-approvers.index', 'icon' => 'user-check', 'permission' => 'settings.maintenance_report_material_approvers.edit'],
                    ['label' => 'settings.nav_maintenance_report_requested_material_approvers', 'route' => 'settings.maintenance-report-requested-material-approvers.index', 'icon' => 'user-check', 'permission' => 'settings.maintenance_report_requested_material_approvers.edit'],
                    ['label' => 'maintenance.notification_settings', 'route' => 'settings.maintenance-notifications.index', 'icon' => 'bell', 'permission' => 'settings.maintenance_notifications.edit'],
                ],
            ],
        ],
    ],

    // ──────────────────────────────────────────────────────────────────────────
    // MATERIAL ORDER TICKETS MODULE  ← item 13 (Dec 2026 batch): a simple, company-wide
    // "I need this material/item" ticket, open to every employee (see material_orders.view).
    // ──────────────────────────────────────────────────────────────────────────
    'material_orders' => [
        'name'        => 'material_orders.module_name',
        'description' => 'material_orders.module_desc',
        'icon'        => 'cart-shopping',
        'color'       => 'amber',
        'route'       => 'material-order-tickets.index',
        'permission'  => 'material_orders.view',
        'gradient'    => 'from-amber-500 to-amber-700',
        'sections'    => [
            [
                'label' => 'material_orders.section_tickets',
                'items' => [
                    ['label' => 'material_orders.nav_tickets', 'route' => 'material-order-tickets.index', 'icon' => 'cart-shopping', 'permission' => 'material_orders.view'],
                    ['label' => 'material_orders.nav_new_ticket', 'route' => 'material-order-tickets.create', 'icon' => 'plus', 'permission' => 'material_orders.view'],
                ],
            ],
            [
                'label' => 'material_orders.section_external_tickets',
                'items' => [
                    ['label' => 'material_orders.nav_external_tickets', 'route' => 'external-material-order-tickets.index', 'icon' => 'truck-fast', 'permission' => 'material_orders.external.view'],
                ],
            ],
        ],
    ],

];
