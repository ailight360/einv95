<?php
/**
 * Work-Order helper functions shared between
 *   modules/work_order/ajax_work_order.php
 *   modules/stock_out/ajax_stock_out.php
 *
 * Require config.php (and therefore db()) before including this file.
 */

/**
 * Recalculate qty_delivered for every WO item by summing quantities
 * from all stock_out_items that are linked to this work order.
 */
function sync_wo_delivered(int $wo_id, PDO $pdo): void
{
    // All linked stock_outs for this WO
    $linked = $pdo->prepare('SELECT stock_out_id FROM work_order_stock_out WHERE wo_id=?');
    $linked->execute([$wo_id]);
    $so_ids = array_column($linked->fetchAll(), 'stock_out_id');

    if (empty($so_ids)) {
        $pdo->prepare('UPDATE work_order_items SET qty_delivered=0 WHERE wo_id=?')->execute([$wo_id]);
        return;
    }

    // Get WO items
    $items = $pdo->prepare('SELECT * FROM work_order_items WHERE wo_id=? ORDER BY sort_order,id');
    $items->execute([$wo_id]);
    $wo_items = $items->fetchAll();
    if (empty($wo_items)) return;

    // Fetch all stock_out_items from the linked SOs, resolving both single-product
    // and group-product names so matching works regardless of row_type
    $in  = implode(',', array_fill(0, count($so_ids), '?'));
    $soi = $pdo->prepare("
        SELECT
            soi.qty,
            soi.row_type,
            COALESCE(dp.value, '')  AS product_name,
            COALESCE(g.name,  '')   AS group_name
        FROM stock_out_items soi
        LEFT JOIN dropdown_values dp ON soi.product_id = dp.id
        LEFT JOIN group_products  g  ON soi.group_id   = g.id
        WHERE soi.stock_out_id IN ($in)");
    $soi->execute($so_ids);

    // Build delivered map: lowercase name => total qty
    $delivered_map = [];
    foreach ($soi->fetchAll() as $r) {
        $name = $r['row_type'] === 'group' ? $r['group_name'] : $r['product_name'];
        $key  = strtolower(trim($name));
        if ($key === '') continue;
        $delivered_map[$key] = ($delivered_map[$key] ?? 0) + (float)$r['qty'];
    }

    // Match WO items by description (case-insensitive)
    foreach ($wo_items as $wi) {
        $key = strtolower(trim($wi['description']));
        $del = $delivered_map[$key] ?? 0;
        $pdo->prepare('UPDATE work_order_items SET qty_delivered=? WHERE id=?')
            ->execute([$del, $wi['id']]);
    }
}

/**
 * Recalculate work order status automatically based on item quantities.
 * Never overrides a 'cancelled' status.
 */
function sync_wo_status(int $wo_id, PDO $pdo): void
{
    $items = $pdo->prepare('SELECT qty_ordered, qty_delivered FROM work_order_items WHERE wo_id=?');
    $items->execute([$wo_id]);
    $rows = $items->fetchAll();
    if (empty($rows)) return;

    // Do not override a manually cancelled WO
    $cur = $pdo->prepare('SELECT status FROM work_orders WHERE id=?');
    $cur->execute([$wo_id]);
    if ($cur->fetchColumn() === 'cancelled') return;

    $total_ord = array_sum(array_column($rows, 'qty_ordered'));
    $total_del = array_sum(array_column($rows, 'qty_delivered'));

    if      ($total_del <= 0)              $status = 'pending';
    elseif  ($total_del >= $total_ord)     $status = 'delivered';
    else                                   $status = 'in_progress';

    $pdo->prepare('UPDATE work_orders SET status=?,updated_at=NOW() WHERE id=?')
        ->execute([$status, $wo_id]);
}
