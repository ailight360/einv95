<?php
// includes/module_map.php — Central module registry
// Used by: header.php (nav filtering) and settings (Module Manager UI).
//
// Keys must match the nav $active strings used in include_layout_header().
//   label      → Display name
//   group      → Nav section heading (INVENTORY | STOCK TRANSACTIONS | SALES | PURCHASES | FINANCE | HR | SYSTEM)
//   icon       → SVG icon ID (from icons.svg, no 'icon-' prefix needed for display)
//   depends_on → Keys of modules THIS module requires to function fully
//   admin_only → Only shown / accessible to admins
//   desc       → Short description for Module Manager UI

return [

    /* ── Inventory ──────────────────────────────────────────── */
    'inventory' => [
        'label'      => 'Stock Overview',
        'group'      => 'INVENTORY',
        'icon'       => 'box',
        'depends_on' => [],
        'admin_only' => false,
        'desc'       => 'Product stock levels, ledger, and group product tracking.',
    ],
    'resin' => [
        'label'      => 'Resin',
        'group'      => 'INVENTORY',
        'icon'       => 'flask',
        'depends_on' => [],
        'admin_only' => false,
        'desc'       => 'Resin shift records (PP, LLDPE, HDPE, FG PP, TPT, CC).',
    ],
    'material' => [
        'label'      => 'Material',
        'group'      => 'INVENTORY',
        'icon'       => 'grid',
        'depends_on' => [],
        'admin_only' => false,
        'desc'       => 'Material consumption and production records.',
    ],

    /* ── Stock Transactions ─────────────────────────────────── */
    'stock_in' => [
        'label'      => 'Goods Received (GRN)',
        'group'      => 'STOCK TRANSACTIONS',
        'icon'       => 'align-top',
        'depends_on' => ['inventory'],
        'admin_only' => false,
        'desc'       => 'Goods received notes (GRN / stock-in). Requires Inventory.',
    ],
    'stock_out' => [
        'label'      => 'Delivery Challans (DC)',
        'group'      => 'STOCK TRANSACTIONS',
        'icon'       => 'align-bottom',
        'depends_on' => ['inventory'],
        'admin_only' => false,
        'desc'       => 'Delivery challans (stock-out). Requires Inventory.',
    ],
    'work_order' => [
        'label'      => 'Work Orders',
        'group'      => 'STOCK TRANSACTIONS',
        'icon'       => 'note',
        'depends_on' => ['stock_out'],
        'admin_only' => false,
        'desc'       => 'Production work orders linked to delivery challans. Requires Delivery Challan.',
    ],

    /* ── Sales ──────────────────────────────────────────────── */
    'quotation' => [
        'label'      => 'Quotations',
        'group'      => 'SALES',
        'icon'       => 'file-lines',
        'depends_on' => [],
        'admin_only' => false,
        'desc'       => 'Customer quotations and price proposals.',
    ],
    'billing' => [
        'label'      => 'Sales Invoices',
        'group'      => 'SALES',
        'icon'       => 'credit-card',
        'depends_on' => [],
        'admin_only' => false,
        'desc'       => 'Sales invoices (direct or delivery-linked) and payment collection.',
    ],
    'billing_stmt' => [
        'label'      => 'Party Ledger',
        'group'      => 'SALES',
        'icon'       => 'list',
        'depends_on' => ['billing'],
        'admin_only' => false,
        'desc'       => 'Party-wise receivables ledger. Requires Sales Invoices.',
    ],

    /* ── Purchases ──────────────────────────────────────────── */
    'supplier_ledger' => [
        'label'      => 'Supplier Ledger',
        'group'      => 'PURCHASES',
        'icon'       => 'truck',
        'depends_on' => [],
        'admin_only' => false,
        'desc'       => 'Standalone purchase invoices and supplier payment tracking.',
    ],

    /* ── Finance ────────────────────────────────────────────── */
    'expense' => [
        'label'      => 'Expenses',
        'group'      => 'FINANCE',
        'icon'       => 'receipt',
        'depends_on' => [],
        'admin_only' => false,
        'desc'       => 'Expense vouchers with category-based tracking and reporting.',
    ],
    'coa' => [
        'label'      => 'COA',
        'group'      => 'FINANCE',
        'icon'       => 'clipboard-check',
        'depends_on' => [],
        'admin_only' => false,
        'desc'       => 'Certificate of Analysis records for quality control.',
    ],

    /* ── HR ─────────────────────────────────────────────────── */
    'salary' => [
        'label'      => 'HR / Salary',
        'group'      => 'HR',
        'icon'       => 'users',
        'depends_on' => [],
        'admin_only' => false,
        'desc'       => 'Employee management, monthly salary processing, and advance tracking.',
    ],

    /* ── System ─────────────────────────────────────────────── */
    'activity_log' => [
        'label'      => 'Audit Log',
        'group'      => 'SYSTEM',
        'icon'       => 'file-text',
        'depends_on' => [],
        'admin_only' => true,
        'desc'       => 'System-wide activity audit trail. Admin access only.',
    ],
];
