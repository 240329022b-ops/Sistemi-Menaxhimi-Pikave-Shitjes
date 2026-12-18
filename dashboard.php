<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$u = current_user(); $store = store_id();
$isSeller = $u['role'] === 'SELLER';
$only = $isSeller ? (int)$u['user_id'] : null;   // shitësi sheh vetëm shitjet e veta

$today = date('Y-m-d'); $yesterday = date('Y-m-d', strtotime('-1 day'));
$st = sales_stats($today, $today, $store, $only);
$sy = sales_stats($yesterday, $yesterday, $store, $only);
$month = sales_stats(date('Y-m-01'), $today, $store, $only);

// Shitjet 30 ditët e fundit
[$a, $b] = range_bounds(date('Y-m-d', strtotime('-29 day')), $today);
$q = db()->prepare("SELECT DATE(sale_date) d, COUNT(*) n, SUM(total_amount) rev FROM sales WHERE store_id=? AND status='COMPLETED' AND sale_date>=? AND sale_date<?" . ($only ? " AND user_id=$only" : "") . " GROUP BY DATE(sale_date)");
$q->execute([$store, $a, $b]);
$byDay = [];
foreach ($q as $r) $byDay[$r['d']] = ['n' => (int)$r['n'], 'rev' => (float)$r['rev']];
$series = [];
for ($i = 29; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i day"));
    $series[] = ['d' => date('d.m', strtotime($d)), 'rev' => round($byDay[$d]['rev'] ?? 0, 2), 'n' => $byDay[$d]['n'] ?? 0];
}
// Metodat e pagesës (muaji)
[$ma, $mb] = range_bounds(date('Y-m-01'), $today);
$q = db()->prepare("SELECT payment_method m, SUM(total_amount) rev FROM sales WHERE store_id=? AND status='COMPLETED' AND sale_date>=? AND sale_date<?" . ($only ? " AND user_id=$only" : "") . " GROUP BY payment_method");
$q->execute([$store, $ma, $mb]);
$pay = $q->fetchAll();
// Produktet më të shitura (30 ditë)
$q = db()->prepare("SELECT si.product_name name, SUM(si.quantity) qty, SUM(si.subtotal) rev FROM sale_items si JOIN sales s ON s.sale_id=si.sale_id
    WHERE s.store_id=? AND s.status='COMPLETED' AND s.sale_date>=? AND s.sale_date<?" . ($only ? " AND s.user_id=$only" : "") . " GROUP BY si.product_id, si.product_name ORDER BY qty DESC LIMIT 6");
$q->execute([$store, $a, $b]);
$top = $q->fetchAll();
// Shitjet e fundit
$q = db()->prepare("SELECT s.sale_id,s.receipt_no,s.sale_date,s.total_amount,s.payment_method,s.status,u.name seller,c.name customer FROM sales s JOIN users u ON u.user_id=s.user_id LEFT JOIN customers c ON c.customer_id=s.customer_id WHERE s.store_id=?" . ($only ? " AND s.user_id=$only" : "") . " ORDER BY s.sale_date DESC, s.sale_id DESC LIMIT 7");
$q->execute([$store]);
$recent = $q->fetchAll();
// Stoku
$q = db()->prepare("SELECT COUNT(*) total, COALESCE(SUM(stock_quantity*cost_price),0) val, COALESCE(SUM(stock_quantity<=min_stock),0) low, COALESCE(SUM(stock_quantity=0),0) outc FROM products WHERE store_id=? AND is_active=1");
$q->execute([$store]); $inv = $q->fetch();
$q = db()->prepare("SELECT name,stock_quantity,min_stock FROM products WHERE store_id=? AND is_active=1 AND stock_quantity<=min_stock ORDER BY stock_quantity ASC LIMIT 5");
$q->execute([$store]); $low = $q->fetchAll();

$goal = (float)setting('daily_goal', 0);
$goalPct = $goal > 0 ? min(100, $st['revenue'] / $goal * 100) : 0;
$h = (int)date('G');
$greet = $h < 12 ? 'Mirëmëngjes' : ($h < 18 ? 'Mirëdita' : 'Mirëmbrëma');

$page_title = 'Dashboard'; $active = 'dashboard'; $use_charts = true;
require __DIR__ . '/includes/header.php';
?>
<div class="hero mb-4">
  <div class="row align-items-center g-3">
    <div class="col-lg-7">
      <h2><?= $greet ?>, <?= e(explode(' ', $u['name'])[0]) ?> 👋</h2>
      <p>Sot ke <b><?= $st['cnt'] ?></b> shitje me qarkullim <b><?= money($st['revenue']) ?></b><?= $isSeller ? '' : ' dhe fitim ' . '<b>' . money($st['profit']) . '</b>' ?>.</p>
      <div class="mt-3 d-flex gap-2 flex-wrap"><a href="pos.php" class="btn btn-light"><i class="bi bi-upc-scan me-1"></i> Hap terminalin POS</a><a href="sales.php" class="btn btn-outline-light">Shitjet</a></div>
    </div>
    <div class="col-lg-5" style="position:relative;z-index:1">
      <?php if ($goal > 0): ?>
      <div class="d-flex justify-content-between small fw-semibold"><span><i class="bi bi-bullseye me-1"></i>Objektivi ditor</span><span><?= number_format($goalPct, 0) ?>%</span></div>
      <div class="goal-bar"><div style="width:<?= number_format($goalPct, 1, '.', '') ?>%"></div></div>
      <small style="opacity:.8"><?= money($st['revenue']) ?> nga <?= money($goal) ?></small>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-12 col-sm-6 col-xl-3"><div class="kpi"><div class="kpi-top"><div class="kpi-label">Qarkullimi sot</div><div class="kpi-ico c1"><i class="bi bi-cash-stack"></i></div></div>
    <div class="kpi-value" data-count="<?= $st['revenue'] ?>" data-dec="2" data-suffix=" <?= e(setting('currency', '€')) ?>"><?= money($st['revenue']) ?></div>
    <div class="kpi-foot"><?= trend_badge(pct_change($st['revenue'], $sy['revenue'])) ?> kundrejt dje</div></div></div>
  <div class="col-12 col-sm-6 col-xl-3"><div class="kpi"><div class="kpi-top"><div class="kpi-label">Shitje sot</div><div class="kpi-ico c4"><i class="bi bi-receipt"></i></div></div>
    <div class="kpi-value" data-count="<?= $st['cnt'] ?>"><?= $st['cnt'] ?></div>
    <div class="kpi-foot"><?= trend_badge(pct_change($st['cnt'], $sy['cnt'])) ?> kundrejt dje</div></div></div>
  <?php if (!$isSeller): ?>
  <div class="col-12 col-sm-6 col-xl-3"><div class="kpi"><div class="kpi-top"><div class="kpi-label">Fitimi sot</div><div class="kpi-ico c2"><i class="bi bi-graph-up-arrow"></i></div></div>
    <div class="kpi-value" data-count="<?= $st['profit'] ?>" data-dec="2" data-suffix=" <?= e(setting('currency', '€')) ?>"><?= money($st['profit']) ?></div>
    <div class="kpi-foot"><?= trend_badge(pct_change($st['profit'], $sy['profit'])) ?> marzhi <?= number_format($st['margin'], 1) ?>%</div></div></div>
  <div class="col-12 col-sm-6 col-xl-3"><div class="kpi"><div class="kpi-top"><div class="kpi-label">Vlera e stokut</div><div class="kpi-ico c3"><i class="bi bi-boxes"></i></div></div>
    <div class="kpi-value" data-count="<?= (float)$inv['val'] ?>" data-dec="2" data-suffix=" <?= e(setting('currency', '€')) ?>"><?= money($inv['val']) ?></div>
    <div class="kpi-foot"><i class="bi bi-box-seam"></i> <?= (int)$inv['total'] ?> produkte aktive</div></div></div>
  <?php else: ?>
  <div class="col-12 col-sm-6 col-xl-3"><div class="kpi"><div class="kpi-top"><div class="kpi-label">Shporta mesatare</div><div class="kpi-ico c2"><i class="bi bi-basket2-fill"></i></div></div>
    <div class="kpi-value"><?= money($st['avg']) ?></div><div class="kpi-foot"><i class="bi bi-bag"></i> <?= $st['items'] ?> artikuj sot</div></div></div>
  <div class="col-12 col-sm-6 col-xl-3"><div class="kpi"><div class="kpi-top"><div class="kpi-label">Qarkullimi i muajit</div><div class="kpi-ico c3"><i class="bi bi-calendar3"></i></div></div>
    <div class="kpi-value"><?= money($month['revenue']) ?></div><div class="kpi-foot"><i class="bi bi-receipt"></i> <?= $month['cnt'] ?> shitje</div></div></div>
  <?php endif; ?>
</div>

<div class="row g-4 mb-4">
  <div class="col-xl-8"><div class="panel h-100">
    <div class="panel-title"><div><h5>Qarkullimi</h5><small>Shitjet e përfunduara</small></div>
      <div class="d-flex gap-2"><span class="chip active" data-range="7">7 ditë</span><span class="chip" data-range="14">14 ditë</span><span class="chip" data-range="30">30 ditë</span></div></div>
    <div class="chart-box"><canvas id="revChart"></canvas></div>
  </div></div>
  <div class="col-xl-4"><div class="panel h-100">
    <div class="panel-title"><div><h5>Metodat e pagesës</h5><small>Muaji aktual</small></div></div>
    <?php if ($pay): ?><div class="chart-box sm"><canvas id="payChart"></canvas></div><?php else: ?><div class="empty"><i class="bi bi-pie-chart"></i>Pa të dhëna</div><?php endif; ?>
  </div></div>
</div>

<div class="row g-4">
  <div class="col-xl-5"><div class="panel h-100">
    <div class="panel-title"><div><h5>Më të shiturat</h5><small>30 ditët e fundit</small></div></div>
    <?php if (!$top): ?><div class="empty"><i class="bi bi-trophy"></i>Pa të dhëna</div><?php endif;
    $maxq = $top ? max(array_column($top, 'qty')) : 1; foreach ($top as $i => $t): ?>
      <div class="d-flex align-items-center gap-3 mb-3">
        <div class="rank r<?= $i + 1 ?>"><?= $i + 1 ?></div>
        <div class="flex-grow-1"><div class="d-flex justify-content-between"><b><?= e($t['name']) ?></b><span class="text-muted small"><?= (int)$t['qty'] ?> copë · <?= money($t['rev']) ?></span></div>
          <div class="progress mt-1"><div class="progress-bar" style="width:<?= $t['qty'] / $maxq * 100 ?>%;background:var(--grad)"></div></div></div>
      </div>
    <?php endforeach; ?>
  </div></div>
  <div class="col-xl-4"><div class="panel h-100">
    <div class="panel-title"><div><h5>Stoku i ulët</h5><small><?= (int)$inv['low'] ?> produkte nën minimum</small></div><a href="products.php?status=low" class="btn btn-soft btn-sm">Të gjitha</a></div>
    <?php if (!$low): ?><div class="empty"><i class="bi bi-check2-circle"></i>Stoku është në rregull</div><?php endif;
    foreach ($low as $p): $pct = $p['min_stock'] > 0 ? min(100, $p['stock_quantity'] / $p['min_stock'] * 100) : 0; ?>
      <div class="mb-3"><div class="d-flex justify-content-between"><b><?= e($p['name']) ?></b><span class="badge-soft <?= $p['stock_quantity'] == 0 ? 'danger' : 'warning' ?>"><?= (int)$p['stock_quantity'] ?> / <?= (int)$p['min_stock'] ?></span></div>
        <div class="progress mt-1"><div class="progress-bar bg-<?= $p['stock_quantity'] == 0 ? 'danger' : 'warning' ?>" style="width:<?= max(4, $pct) ?>%"></div></div></div>
    <?php endforeach; ?>
  </div></div>
  <div class="col-xl-3"><div class="panel h-100">
    <div class="panel-title"><h5>Veprime të shpejta</h5></div>
    <div class="d-grid gap-2">
      <a class="btn btn-primary" href="pos.php"><i class="bi bi-upc-scan me-2"></i>Shitje e re</a>
      <a class="btn btn-light" href="customers.php"><i class="bi bi-person-plus me-2"></i>Klientët</a>
      <?php if (!$isSeller): ?>
      <a class="btn btn-light" href="products.php"><i class="bi bi-box-seam me-2"></i>Produktet</a>
      <a class="btn btn-light" href="inventory.php"><i class="bi bi-clipboard2-data me-2"></i>Inventari</a>
      <a class="btn btn-light" href="reports.php"><i class="bi bi-bar-chart-line me-2"></i>Raportet</a>
      <?php endif; ?>
    </div>
    <hr><div class="stat-row"><span>Muaji (qarkullim)</span><b><?= money($month['revenue']) ?></b></div>
    <div class="stat-row"><span>Muaji (shitje)</span><b><?= $month['cnt'] ?></b></div>
    <div class="stat-row"><span>Shporta mesatare</span><b><?= money($month['avg']) ?></b></div>
  </div></div>
</div>

<div class="panel flush mt-4">
  <div class="p-3 px-4 panel-title mb-0"><h5>Shitjet e fundit</h5><a href="sales.php" class="btn btn-soft btn-sm">Shiko të gjitha</a></div>
  <div class="table-responsive"><table class="table table-hover"><thead><tr><th>Fatura</th><th>Data</th><th>Shitësi</th><th>Klienti</th><th>Pagesa</th><th class="text-end">Totali</th><th></th></tr></thead><tbody>
  <?php foreach ($recent as $r): ?><tr>
    <td><a class="fw-bold" href="sale_view.php?id=<?= (int)$r['sale_id'] ?>"><?= e($r['receipt_no'] ?: '#' . $r['sale_id']) ?></a></td>
    <td><?= fmt_dt($r['sale_date']) ?></td><td><?= e($r['seller']) ?></td><td><?= e($r['customer'] ?: '—') ?></td>
    <td><i class="bi <?= pay_icon($r['payment_method']) ?> me-1"></i><?= e(pay_label($r['payment_method'])) ?></td>
    <td class="text-end fw-bold"><?= money($r['total_amount']) ?></td>
    <td><?= $r['status'] === 'REFUNDED' ? '<span class="badge-soft danger">Rimbursuar</span>' : '<span class="badge-soft success">Kryer</span>' ?></td></tr>
  <?php endforeach; if (!$recent): ?><tr><td colspan="7" class="empty">Nuk ka ende shitje.</td></tr><?php endif; ?>
  </tbody></table></div>
</div>

<script>
window.DASH = <?= json_js(['series' => $series, 'pay' => array_map(fn($p) => ['m' => pay_label($p['m']), 'rev' => (float)$p['rev']], $pay)]) ?>;
</script>
<?php $page_scripts = ['assets/dashboard.js']; require __DIR__ . '/includes/footer.php'; ?>
