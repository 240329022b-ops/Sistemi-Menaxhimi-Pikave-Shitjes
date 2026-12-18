<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$store = store_id(); $pdo = db(); $u = current_user(); $type = $_GET['type'] ?? '';
$from = valid_date($_GET['from'] ?? null, date('Y-m-d', strtotime('-29 day'))); $to = valid_date($_GET['to'] ?? null, date('Y-m-d'));
[$a, $b] = range_bounds($from, $to);

if ($type === 'sales') {
    $where = ["s.store_id=?", "s.sale_date>=?", "s.sale_date<?"]; $p = [$store, $a, $b];
    if ($u['role'] === 'SELLER') { $where[] = "s.user_id=?"; $p[] = $u['user_id']; } elseif ((int)($_GET['seller'] ?? 0)) { $where[] = "s.user_id=?"; $p[] = (int)$_GET['seller']; }
    if (in_array($_GET['status'] ?? '', ['COMPLETED', 'REFUNDED'], true)) { $where[] = "s.status=?"; $p[] = $_GET['status']; }
    if (in_array($_GET['pay'] ?? '', ['CASH', 'CARD', 'OTHER'], true)) { $where[] = "s.payment_method=?"; $p[] = $_GET['pay']; }
    if (trim($_GET['q'] ?? '') !== '') { $where[] = "(s.receipt_no LIKE ? OR c.name LIKE ?)"; $p[] = '%' . trim($_GET['q']) . '%'; $p[] = '%' . trim($_GET['q']) . '%'; }
    $st = $pdo->prepare("SELECT s.receipt_no,s.sale_date,u.name seller,c.name customer,s.subtotal,s.discount_amount,s.tax_amount,s.total_amount,s.payment_method,s.status FROM sales s JOIN users u ON u.user_id=s.user_id LEFT JOIN customers c ON c.customer_id=s.customer_id WHERE " . implode(' AND ', $where) . " ORDER BY s.sale_date DESC");
    $st->execute($p);
    csv_download("shitjet_{$from}_{$to}.csv", ['Fatura', 'Data', 'Shitësi', 'Klienti', 'Nëntotali', 'Zbritje', 'TVSH', 'Totali', 'Pagesa', 'Statusi'],
        array_map(fn($r) => [$r['receipt_no'], $r['sale_date'], $r['seller'], $r['customer'], $r['subtotal'], $r['discount_amount'], $r['tax_amount'], $r['total_amount'], pay_label($r['payment_method']), $r['status'] === 'REFUNDED' ? 'Rimbursuar' : 'Kryer'], $st->fetchAll()));
}
if ($type === 'customers') {
    $st = $pdo->prepare("SELECT name,phone,email,loyalty_points,total_spent,created_at FROM customers WHERE store_id=? ORDER BY name"); $st->execute([$store]);
    csv_download('klientet.csv', ['Emri', 'Telefoni', 'Email', 'Pikë', 'Shpenzuar', 'Regjistruar'], array_map('array_values', $st->fetchAll()));
}
if (!is_manager()) { http_response_code(403); exit('Nuk keni leje.'); }
if ($type === 'products') {
    $st = $pdo->prepare("SELECT p.sku,p.name,c.name cat,p.price,p.cost_price,p.stock_quantity,p.min_stock,s.name sup,p.is_active FROM products p JOIN categories c ON c.category_id=p.category_id LEFT JOIN suppliers s ON s.supplier_id=p.supplier_id WHERE p.store_id=? ORDER BY p.name");
    $st->execute([$store]);
    // Formati përputhet me importin: name;price;sku;cost;stock;min_stock;category
    csv_download('produktet.csv', ['name', 'price', 'sku', 'cost', 'stock', 'min_stock', 'category', 'supplier', 'active'],
        array_map(fn($r) => [$r['name'], $r['price'], $r['sku'], $r['cost_price'], $r['stock_quantity'], $r['min_stock'], $r['cat'], $r['sup'], $r['is_active']], $st->fetchAll()));
}
if ($type === 'movements') {
    $st = $pdo->prepare("SELECT m.created_at,p.name,m.type,m.quantity_change,m.stock_after,u.name uname,m.note FROM stock_movements m JOIN products p ON p.product_id=m.product_id LEFT JOIN users u ON u.user_id=m.user_id WHERE p.store_id=? AND m.created_at>=? AND m.created_at<? ORDER BY m.created_at DESC");
    $st->execute([$store, $a, $b]);
    csv_download("lëvizjet_stokut_{$from}_{$to}.csv", ['Data', 'Produkti', 'Lloji', 'Ndryshimi', 'Stoku pas', 'Përdoruesi', 'Shënim'],
        array_map(fn($r) => [$r['created_at'], $r['name'], move_label($r['type']), $r['quantity_change'], $r['stock_after'], $r['uname'], $r['note']], $st->fetchAll()));
}
if ($type === 'report') {
    $st = $pdo->prepare("SELECT DATE(s.sale_date) d, COUNT(*) n, SUM(s.total_amount) rev, SUM(s.discount_amount) disc, SUM(s.total_amount - s.tax_amount - COALESCE(c.cost,0)) profit
        FROM sales s LEFT JOIN (SELECT sale_id,SUM(quantity*cost_price) cost FROM sale_items GROUP BY sale_id) c ON c.sale_id=s.sale_id
        WHERE s.store_id=? AND s.status='COMPLETED' AND s.sale_date>=? AND s.sale_date<? GROUP BY DATE(s.sale_date) ORDER BY d");
    $st->execute([$store, $a, $b]);
    csv_download("raport_{$from}_{$to}.csv", ['Data', 'Shitje', 'Qarkullim', 'Zbritje', 'Fitim'], array_map(fn($r) => [$r['d'], $r['n'], $r['rev'], $r['disc'], round((float)$r['profit'], 2)], $st->fetchAll()));
}
http_response_code(400); exit('Lloj i panjohur eksporti.');
