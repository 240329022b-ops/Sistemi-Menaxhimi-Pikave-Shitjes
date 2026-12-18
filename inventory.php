<?php
require_once __DIR__ . '/includes/functions.php';
require_role(['ADMIN', 'MANAGER']);
$store = store_id(); $pdo = db();

$type = $_GET['type'] ?? ''; $pid = (int)($_GET['product'] ?? 0);
$from = valid_date($_GET['from'] ?? null, date('Y-m-d', strtotime('-29 day'))); $to = valid_date($_GET['to'] ?? null, date('Y-m-d'));
[$a, $b] = range_bounds($from, $to);
$where = ["p.store_id=?", "m.created_at>=?", "m.created_at<?"]; $params = [$store, $a, $b];
if (in_array($type, ['INITIAL', 'SALE', 'RESTOCK', 'ADJUSTMENT', 'REFUND'], true)) { $where[] = "m.type=?"; $params[] = $type; }
if ($pid) { $where[] = "m.product_id=?"; $params[] = $pid; }
$W = implode(' AND ', $where);
$cnt = $pdo->prepare("SELECT COUNT(*) FROM stock_movements m JOIN products p ON p.product_id=m.product_id WHERE $W"); $cnt->execute($params);
$pg = paginate((int)$cnt->fetchColumn(), 20, (int)($_GET['page'] ?? 1));
$l = $pdo->prepare("SELECT m.*,p.name pname,u.name uname FROM stock_movements m JOIN products p ON p.product_id=m.product_id LEFT JOIN users u ON u.user_id=m.user_id WHERE $W ORDER BY m.created_at DESC, m.movement_id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}");
$l->execute($params); $moves = $l->fetchAll();

$r = $pdo->prepare("SELECT p.product_id,p.name,p.stock_quantity,p.min_stock,p.cost_price,s.name sup FROM products p LEFT JOIN suppliers s ON s.supplier_id=p.supplier_id
   WHERE p.store_id=? AND p.is_active=1 AND p.stock_quantity<=p.min_stock ORDER BY s.name, p.stock_quantity");
$r->execute([$store]); $reorder = $r->fetchAll();
$totalReorder = 0; foreach ($reorder as &$ro) { $ro['suggest'] = max(1, $ro['min_stock'] * 2 - $ro['stock_quantity']); $ro['cost'] = $ro['suggest'] * $ro['cost_price']; $totalReorder += $ro['cost']; } unset($ro);
$products = $pdo->prepare("SELECT product_id,name FROM products WHERE store_id=? ORDER BY name"); $products->execute([$store]); $products = $products->fetchAll();
$v = $pdo->prepare("SELECT COALESCE(SUM(stock_quantity*cost_price),0) cost, COALESCE(SUM(stock_quantity*price),0) retail, COALESCE(SUM(stock_quantity),0) units FROM products WHERE store_id=? AND is_active=1"); $v->execute([$store]); $val = $v->fetch();

$page_title = 'Inventari'; $active = 'inventory';
require __DIR__ . '/includes/header.php';
page_head('Inventari', 'Lëvizjet e stokut dhe sugjerime për furnizim', '<a class="btn btn-light" href="export.php?type=movements&from=' . e($from) . '&to=' . e($to) . '"><i class="bi bi-filetype-csv me-1"></i>Eksporto lëvizjet</a><button class="btn btn-light" onclick="window.print()"><i class="bi bi-printer me-1"></i>Printo</button>');
?>
<div class="row g-3 mb-4">
  <div class="col-md-4"><div class="kpi"><div class="kpi-label">Njësi në stok</div><div class="kpi-value"><?= number_format((int)$val['units']) ?></div></div></div>
  <div class="col-md-4"><div class="kpi"><div class="kpi-label">Vlera me kosto</div><div class="kpi-value"><?= money($val['cost']) ?></div></div></div>
  <div class="col-md-4"><div class="kpi"><div class="kpi-label">Vlera me çmim shitjeje</div><div class="kpi-value"><?= money($val['retail']) ?></div><div class="kpi-foot">Fitim potencial: <b><?= money($val['retail'] - $val['cost']) ?></b></div></div></div>
</div>

<div class="panel flush mb-4">
  <div class="p-3 px-4 panel-title mb-0"><div><h5><i class="bi bi-cart-plus me-2 text-warning"></i>Lista e furnizimit</h5><small>Produkte nën minimum · sugjerim: deri në 2× minimumin · kosto e vlerësuar <b><?= money($totalReorder) ?></b></small></div></div>
  <div class="table-responsive"><table class="table"><thead><tr><th>Produkti</th><th>Furnitori</th><th class="text-center">Stoku</th><th class="text-center">Min.</th><th class="text-center">Sugjerim</th><th class="text-end">Kosto</th><th></th></tr></thead><tbody>
  <?php foreach ($reorder as $x): ?><tr><td class="fw-semibold"><?= e($x['name']) ?></td><td><?= e($x['sup'] ?: '—') ?></td>
    <td class="text-center"><span class="badge-soft <?= $x['stock_quantity'] == 0 ? 'danger' : 'warning' ?>"><?= (int)$x['stock_quantity'] ?></span></td><td class="text-center"><?= (int)$x['min_stock'] ?></td><td class="text-center fw-bold">+<?= (int)$x['suggest'] ?></td><td class="text-end"><?= money($x['cost']) ?></td>
    <td class="text-end no-print"><a class="btn btn-soft btn-sm" href="products.php?q=<?= urlencode($x['name']) ?>">Furnizo</a></td></tr>
  <?php endforeach; if (!$reorder): ?><tr><td colspan="7"><div class="empty"><i class="bi bi-check2-circle"></i>Asnjë produkt nuk ka nevojë për furnizim.</div></td></tr><?php endif; ?></tbody></table></div>
</div>

<div class="panel flush">
  <div class="p-3 px-4 panel-title mb-0"><h5>Regjistri i lëvizjeve</h5></div>
  <form class="filter-bar" method="get">
    <select class="form-select grow" name="product"><option value="0">Të gjitha produktet</option><?php foreach ($products as $p): ?><option value="<?= $p['product_id'] ?>" <?= $pid == $p['product_id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select>
    <select class="form-select" name="type"><option value="">Çdo lloj</option><?php foreach (['SALE', 'RESTOCK', 'ADJUSTMENT', 'REFUND', 'INITIAL'] as $t): ?><option value="<?= $t ?>" <?= $type === $t ? 'selected' : '' ?>><?= e(move_label($t)) ?></option><?php endforeach; ?></select>
    <input type="date" class="form-control" name="from" value="<?= e($from) ?>"><input type="date" class="form-control" name="to" value="<?= e($to) ?>">
    <button class="btn btn-primary">Filtro</button><a class="btn btn-light" href="inventory.php">Pastro</a>
  </form>
  <div class="table-responsive"><table class="table table-hover"><thead><tr><th>Data</th><th>Produkti</th><th>Lloji</th><th class="text-end">Ndryshimi</th><th class="text-end">Stoku pas</th><th>Përdoruesi</th><th>Shënim</th></tr></thead><tbody>
  <?php foreach ($moves as $m): ?><tr><td><?= fmt_dt($m['created_at']) ?></td><td class="fw-semibold"><?= e($m['pname']) ?></td><td><span class="badge-soft <?= move_class($m['type']) ?>"><?= e(move_label($m['type'])) ?></span></td>
    <td class="text-end fw-bold <?= $m['quantity_change'] > 0 ? 'text-success' : 'text-danger' ?>"><?= $m['quantity_change'] > 0 ? '+' : '' ?><?= (int)$m['quantity_change'] ?></td><td class="text-end"><?= (int)$m['stock_after'] ?></td><td><?= e($m['uname'] ?: '—') ?></td><td class="text-muted small"><?= e($m['note']) ?></td></tr>
  <?php endforeach; if (!$moves): ?><tr><td colspan="7"><div class="empty"><i class="bi bi-clipboard2-data"></i>Asnjë lëvizje në këtë periudhë.</div></td></tr><?php endif; ?></tbody></table></div>
  <?= pagination_html($pg) ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
