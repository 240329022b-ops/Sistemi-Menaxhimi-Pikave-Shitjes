<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$u = current_user(); $store = store_id(); $isSeller = $u['role'] === 'SELLER';

$from = valid_date($_GET['from'] ?? null, date('Y-m-d', strtotime('-29 day')));
$to = valid_date($_GET['to'] ?? null, date('Y-m-d'));
$status = $_GET['status'] ?? ''; $pay = $_GET['pay'] ?? ''; $seller = (int)($_GET['seller'] ?? 0); $qs = trim($_GET['q'] ?? '');
[$a, $b] = range_bounds($from, $to);
$where = ["s.store_id=?", "s.sale_date>=?", "s.sale_date<?"]; $params = [$store, $a, $b];
if ($isSeller) { $where[] = "s.user_id=?"; $params[] = $u['user_id']; }
elseif ($seller) { $where[] = "s.user_id=?"; $params[] = $seller; }
if (in_array($status, ['COMPLETED', 'REFUNDED'], true)) { $where[] = "s.status=?"; $params[] = $status; }
if (in_array($pay, ['CASH', 'CARD', 'OTHER'], true)) { $where[] = "s.payment_method=?"; $params[] = $pay; }
if ($qs !== '') { $where[] = "(s.receipt_no LIKE ? OR c.name LIKE ?)"; $params[] = "%$qs%"; $params[] = "%$qs%"; }
$W = implode(' AND ', $where);
$from_sql = "FROM sales s JOIN users u ON u.user_id=s.user_id LEFT JOIN customers c ON c.customer_id=s.customer_id WHERE $W";

$t = db()->prepare("SELECT COUNT(*) n, COALESCE(SUM(CASE WHEN s.status='COMPLETED' THEN s.total_amount END),0) rev,
    COALESCE(SUM(CASE WHEN s.status='REFUNDED' THEN s.total_amount END),0) refd " . $from_sql);
$t->execute($params); $sum = $t->fetch();
$pg = paginate((int)$sum['n'], 15, (int)($_GET['page'] ?? 1));
$l = db()->prepare("SELECT s.sale_id,s.receipt_no,s.sale_date,s.total_amount,s.payment_method,s.status,u.name seller,c.name customer,
    (SELECT SUM(quantity) FROM sale_items WHERE sale_id=s.sale_id) items $from_sql ORDER BY s.sale_date DESC, s.sale_id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}");
$l->execute($params); $rows = $l->fetchAll();
$sellers = $isSeller ? [] : db()->query("SELECT user_id,name FROM users ORDER BY name")->fetchAll();

$exportUrl = 'export.php?type=sales&' . http_build_query(['from' => $from, 'to' => $to, 'status' => $status, 'pay' => $pay, 'seller' => $seller, 'q' => $qs]);
$page_title = 'Shitjet'; $active = 'sales';
require __DIR__ . '/includes/header.php';
page_head('Shitjet', $isSeller ? 'Shitjet e tua' : 'Historiku i të gjitha shitjeve', '<a class="btn btn-light" href="' . e($exportUrl) . '"><i class="bi bi-filetype-csv me-1"></i>Eksporto CSV</a><a class="btn btn-primary" href="pos.php"><i class="bi bi-plus-lg me-1"></i>Shitje e re</a>');
?>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="kpi"><div class="kpi-label">Shitje (sipas filtrit)</div><div class="kpi-value"><?= (int)$sum['n'] ?></div></div></div>
  <div class="col-md-4"><div class="kpi"><div class="kpi-label">Qarkullim i kryer</div><div class="kpi-value"><?= money($sum['rev']) ?></div></div></div>
  <div class="col-md-4"><div class="kpi"><div class="kpi-label">Të rimbursuara</div><div class="kpi-value text-danger"><?= money($sum['refd']) ?></div></div></div>
</div>
<div class="panel flush">
  <form class="filter-bar" method="get">
    <div class="input-icon grow"><i class="bi bi-search"></i><input class="form-control" name="q" value="<?= e($qs) ?>" placeholder="Kërko faturë ose klient…"></div>
    <input type="date" class="form-control" name="from" value="<?= e($from) ?>"><input type="date" class="form-control" name="to" value="<?= e($to) ?>">
    <select class="form-select" name="status"><option value="">Të gjitha statuset</option><option value="COMPLETED" <?= $status === 'COMPLETED' ? 'selected' : '' ?>>Kryer</option><option value="REFUNDED" <?= $status === 'REFUNDED' ? 'selected' : '' ?>>Rimbursuar</option></select>
    <select class="form-select" name="pay"><option value="">Çdo pagesë</option><?php foreach (['CASH', 'CARD', 'OTHER'] as $m): ?><option value="<?= $m ?>" <?= $pay === $m ? 'selected' : '' ?>><?= e(pay_label($m)) ?></option><?php endforeach; ?></select>
    <?php if (!$isSeller): ?><select class="form-select" name="seller"><option value="0">Çdo shitës</option><?php foreach ($sellers as $s): ?><option value="<?= $s['user_id'] ?>" <?= $seller == $s['user_id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select><?php endif; ?>
    <button class="btn btn-primary"><i class="bi bi-funnel me-1"></i>Filtro</button><a class="btn btn-light" href="sales.php">Pastro</a>
  </form>
  <div class="table-responsive"><table class="table table-hover"><thead><tr><th>Fatura</th><th>Data</th><th>Shitësi</th><th>Klienti</th><th>Artikuj</th><th>Pagesa</th><th class="text-end">Totali</th><th>Statusi</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr>
    <td><a class="fw-bold" href="sale_view.php?id=<?= (int)$r['sale_id'] ?>"><?= e($r['receipt_no'] ?: '#' . $r['sale_id']) ?></a></td>
    <td><?= fmt_dt($r['sale_date']) ?></td><td><?= e($r['seller']) ?></td><td><?= e($r['customer'] ?: '—') ?></td><td><?= (int)$r['items'] ?></td>
    <td><i class="bi <?= pay_icon($r['payment_method']) ?> me-1 text-muted"></i><?= e(pay_label($r['payment_method'])) ?></td>
    <td class="text-end fw-bold"><?= money($r['total_amount']) ?></td>
    <td><?= $r['status'] === 'REFUNDED' ? '<span class="badge-soft danger">Rimbursuar</span>' : '<span class="badge-soft success">Kryer</span>' ?></td>
    <td class="text-end"><a class="btn btn-light btn-icon" href="sale_view.php?id=<?= (int)$r['sale_id'] ?>"><i class="bi bi-eye"></i></a></td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="9"><div class="empty"><i class="bi bi-receipt"></i>Asnjë shitje nuk u gjet për këtë filtër.</div></td></tr><?php endif; ?>
  </tbody></table></div>
  <?= pagination_html($pg) ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
