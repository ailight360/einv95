<?php
// ajax_search_index.php — Global search index endpoint
// Returns a JSON object of grouped searchable records.
// Called once per page load (lazy) by app.js on first Ctrl+K.

require_once 'includes/config.php';
require_once 'includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

$results = [];
$base = APP_BASE;

try {
    $pdo = db();

    // ── Sales Invoices ──────────────────────────────────────
    if (is_module_enabled('billing')) {
        $rows = $pdo->query(
            "SELECT inv_no AS ref, party_name AS label,
                    CONCAT('{$base}/modules/billing/index.php') AS url
             FROM invoices
             ORDER BY id DESC
             LIMIT 300"
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['url']  = $base . '/modules/billing/index.php';
            $r['type'] = 'Sales Invoice';
            $r['meta'] = $r['ref'];
        }
        $results['invoices'] = $rows;
    }

    // ── Quotations ──────────────────────────────────────────
    if (is_module_enabled('quotation')) {
        $rows = $pdo->query(
            "SELECT q.quote_no AS ref, c.name AS label,
                    'Quotation' AS type
             FROM quotations q
             LEFT JOIN companies c ON q.company_id = c.id
             ORDER BY q.id DESC
             LIMIT 200"
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['url']  = $base . '/modules/quotation/index.php';
            $r['meta'] = $r['ref'];
        }
        $results['quotations'] = $rows;
    }

    // ── Work Orders ─────────────────────────────────────────
    if (is_module_enabled('work_order')) {
        $rows = $pdo->query(
            "SELECT wo_no AS ref, dc_no AS label,
                    'Work Order' AS type
             FROM work_orders
             ORDER BY id DESC
             LIMIT 200"
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['url']  = $base . '/modules/work_order/index.php';
            $r['meta'] = $r['ref'];
        }
        $results['work_orders'] = $rows;
    }

    // ── GRN (Stock In) ──────────────────────────────────────
    if (is_module_enabled('stock_in')) {
        $rows = $pdo->query(
            "SELECT grn_no AS ref, '' AS label,
                    'GRN' AS type
             FROM stock_in
             ORDER BY id DESC
             LIMIT 200"
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['url']   = $base . '/modules/stock_in/index.php';
            $r['label'] = $r['ref'];
            $r['meta']  = '';
        }
        $results['stock_in'] = $rows;
    }

    // ── Delivery Challans (Stock Out) ───────────────────────
    if (is_module_enabled('stock_out')) {
        $rows = $pdo->query(
            "SELECT dc_no AS ref, party_name AS label,
                    'Delivery Challan' AS type
             FROM stock_out
             ORDER BY id DESC
             LIMIT 200"
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['url']  = $base . '/modules/stock_out/index.php';
            $r['meta'] = $r['ref'];
        }
        $results['stock_out'] = $rows;
    }

    // ── Parties / Companies ─────────────────────────────────
    $rows = $pdo->query(
        "SELECT id, name AS label, '' AS ref,
                'Party' AS type
         FROM companies
         ORDER BY name
         LIMIT 300"
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['url']  = $base . '/modules/billing/statement.php';
        $r['meta'] = '';
    }
    $results['parties'] = $rows;

    // ── Employees ───────────────────────────────────────────
    if (is_module_enabled('salary')) {
        $rows = $pdo->query(
            "SELECT id, name AS label, employee_id AS ref,
                    'Employee' AS type
             FROM employees
             WHERE status = 'active'
             ORDER BY name
             LIMIT 200"
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['url']  = $base . '/modules/salary/employees.php';
            $r['meta'] = $r['ref'];
        }
        $results['employees'] = $rows;
    }

} catch (Throwable $e) {
    // Return empty results silently — search is non-critical
    $results = [];
}

echo json_encode($results, JSON_UNESCAPED_UNICODE);
