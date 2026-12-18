<?php
require_once __DIR__ . '/includes/functions.php';
require_role(['ADMIN', 'MANAGER']);
$store = store_id(); $pdo = db();

$from = valid_date($_GET['from'] ?? null, date('Y-m-d', strtotime('-29 day')));
$to = valid_date($_GET['to'] ?? null, date('Y-m-d'));
if ($from > $to) [$from, $to] = [$to, $from];
if ((strtotime($to) - strtotime($from)) / 86400 > 365) $from = date('Y-m-d', strtotime($to . ' -365 day'));
$days = (int)((strtotime($to) - strtotime($from)) / 86400) + 1;
$prevTo = date('Y-m-d', strtotime($from . ' -1 day')); $prevFrom = date('Y-m-d', strtotime($prevTo . ' -' . ($days - 1) . ' day'));
[$a, $b] = range_bounds($from, $to);

$cur = sales_stats($from, $to, $store); $prev = sales_stats($prevFrom, $prevTo, $store);
$rf = $pdo->prepare("SELECT COUNT(*) n, COALESCE(SUM(total_amount),0) v FROM sales WHERE store_id=? AND status='REFUNDED' AND sale_date>=? AND sale_date<?"); $rf->execute([$store, $a, $b]); $ref = $rf->fetch();

$q = $pdo->prepare("SELECT DATE(s.sale_date) d, COUNT(*) n, SUM(s.total_amount) rev, SUM(s.total_amount - s.tax_amount - COALESCE(c.cost,0)) profit
    FROM sales s LEFT JOIN (SELECT sale_id,SUM(quantity*cost_price) cost FROM sale_items GROUP BY sale_id) c ON c.sale_id=s.sale_id
    WHERE s.store_id=? AND s.status='COMPLETED' AND s.sale_date>=? AND s.sale_date<? GROUP BY DATE(s.sale_date)");
$q->execute([$store, $a, $b]); $byDay = []; foreach ($q as $r) $byDay[$r['d']] = $r;
$daily = []; for ($i = 0; $i < $days; $i++) { $d = date('Y-m-d', strtotime($from . " +$i day")); $daily[] = ['d' => date('d.m', strtotime($d)), 'rev' => round((float)($byDay[$d]['rev'] ?? 0), 2), 'profit' => round((float)($byDay[$d]['profit'] ?? 0), 2), 'n' => (int)($byDay[$d]['n'] ?? 0)]; }

$q = $pdo->prepare("SELECT c.name, c.color, SUM(si.subtotal) rev, SUM(si.quantity) qty FROM sale_items si JOIN sales s ON s.sale_id=si.sale_id JOIN products p ON p.product_id=si.product_id JOIN categories c ON c.category_id=p.category_id
    WHERE s.store_id=? AND s.status='COMPLETED' AND s.sale_date>=? AND s.sale_date<? GROUP BY c.category_id ORDER BY rev DESC");
$q->execute([$store, $a, $b]); $byCat = $q->fetchAll();
$q = $pdo->prepare("SELECT payment_method m, COUNT(*) n, SUM(total_amount) rev FROM sales WHERE store_id=? AND status='COMPLETED' AND sale_date>=? AND sale_date<? GROUP BY payment_method");
$q->execute([$store, $a, $b]); $byPay = $q->fetchAll();
$q = $pdo->prepare("SELECT HOUR(sale_date) h, COUNT(*) n, SUM(total_amount) rev FROM sales WHERE store_id=? AND status='COMPLETED' AND sale_date>=? AND sale_date<? GROUP BY HOUR(sale_date)");
$q->execute([$store, $a, $b]); $hrs = array_fill(0, 24, 0); $hrRev = array_fill(0, 24, 0.0); foreach ($q as $r) { $hrs[(int)$r['h']] = (int)$r['n']; $hrRev[(int)$r['h']] = (float)$r['rev']; }
$q = $pdo->prepare("SELECT u.name, COUNT(*) n, SUM(s.total_amount) rev FROM sales s JOIN users u ON u.user_id=s.user_id WHERE s.store_id=? AND s.status='COMPLETED' AND s.sale_date>=? AND s.sale_date<? GROUP BY u.user_id ORDER BY rev DESC");
$q->execute([$store, $a, $b]); $bySeller = $q->fetchAll();
$q = $pdo->prepare("SELECT si.product_name name, SUM(si.quantity) qty, SUM(si.subtotal) rev, SUM(si.subtotal - si.quantity*si.cost_price) profit FROM sale_items si JOIN sales s ON s.sale_id=si.sale_id
    WHERE s.store_id=? AND s.status='COMPLETED' AND s.sale_date>=? AND s.sale_date<? GROUP BY si.product_id, si.product_name ORDER BY rev DESC LIMIT 10");
$q->execute([$store, $a, $b]); $topP = $q->fetchAll();
$q = $pdo->prepare("SELECT c.customer_id, c.name, COUNT(*) n, SUM(s.total_amount) rev FROM sales s JOIN customers c ON c.customer_id=s.customer_id WHERE s.store_id=? AND s.status='COMPLETED' AND s.sale_date>=? AND s.sale_date<? GROUP BY c.customer_id ORDER BY rev DESC LIMIT 5");
$q->execute([$store, $a, $b]); $topC = $q->fetchAll();
$peak = array_search(max($hrs), $hrs);

$presets = ['Sot' => [date('Y-m-d'), date('Y-m-d')], 'Dje' => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))], '7 ditë' => [date('Y-m-d', strtotime('-6 day')), date('Y-m-d')],
    '30 ditë' => [date('Y-m-d', strtotime('-29 day')), date('Y-m-d')], 'Ky muaj' => [date('Y-m-01'), date('Y-m-d')], 'Viti' => [date('Y-01-01'), date('Y-m-d')]];
$page_title = 'Raportet'; $active = 'reports'; $use_charts = true;
require __DIR__ . '/includes/header.php';
page_head('Raportet', fmt_date($from) . ' – ' . fmt_date($to) . ' · ' . $days . ' ditë', '<a class="btn btn-light" href="export.php?type=report&from=' . e($from) . '&to=' . e($to) . '"><i class="bi bi-filetype-csv me-1"></i>Eksporto CSV</a><button class="btn btn-light" onclick="window.print()"><i class="bi bi-printer me-1"></i>Printo</button>');
?>
<div class="panel mb-4 no-print"><form class="d-flex gap-2 flex-wrap align-items-center" method="get">
  <?php foreach ($presets as $lbl => [$pf, $pt]): ?><a class="chip <?= ($pf === $from && $pt === $to) ? 'active' : '' ?>" href="?from=<?= $pf ?>&to=<?= $pt ?>"><?= $lbl ?></a><?php endforeach; ?>
  <span class="ms-auto d-flex gap-2"><input type="date" class="form-control" name="from" value="<?= e($from) ?>"><input type="date" class="form-control" name="to" value="<?= e($to) ?>"><button class="btn btn-primary">Apliko</button></span>
</form></div>

<div class="row g-3 mb-4">
  <?php $kp = [
    ['Qarkullimi', money($cur['revenue']), pct_change($cur['revenue'], $prev['revenue']), 'c1', 'bi-cash-stack'],
    ['Fitimi', money($cur['profit']), pct_change($cur['profit'], $prev['profit']), 'c2', 'bi-graph-up-arrow'],
    ['Shitje', (string)$cur['cnt'], pct_change($cur['cnt'], $prev['cnt']), 'c4', 'bi-receipt'],
    ['Shporta mesatare', money($cur['avg']), pct_change($cur['avg'], $prev['avg']), 'c3', 'bi-basket2-fill']]; foreach ($kp as $k): ?>
  <div class="col-6 col-xl-3"><div class="kpi"><div class="kpi-top"><div class="kpi-label"><?= $k[0] ?></div><div class="kpi-ico <?= $k[3] ?>"><i class="bi <?= $k[4] ?>"></i></div></div><div class="kpi-value"><?= $k[1] ?></div><div class="kpi-foot"><?= trend_badge($k[2]) ?> kundrejt periudhës së kaluar</div></div></div>
  <?php endforeach; ?>
</div>
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3"><div class="panel"><div class="stat-row"><span>Marzhi i fitimit</span><b><?= number_format($cur['margin'], 1) ?>%</b></div></div></div>
  <div class="col-6 col-xl-3"><div class="panel"><div class="stat-row"><span>Artikuj të shitur</span><b><?= $cur['items'] ?></b></div></div></div>
  <div class="col-6 col-xl-3"><div class="panel"><div class="stat-row"><span>Zbritje të dhëna</span><b><?= money($cur['discount']) ?></b></div></div></div>
  <div class="col-6 col-xl-3"><div class="panel"><div class="stat-row"><span>Rimbursime</span><b class="text-danger"><?= (int)$ref['n'] ?> · <?= money($ref['v']) ?></b></div></div></div>
</div>

<div class="row g-4 mb-4">
  <div class="col-xl-8"><div class="panel h-100"><div class="panel-title"><h5>Qarkullimi dhe fitimi ditor</h5></div><div class="chart-box"><canvas id="dailyChart"></canvas></div></div></div>
  <div class="col-xl-4"><div class="panel h-100"><div class="panel-title"><h5>Sipas kategorisë</h5></div><?php if ($byCat): ?><div class="chart-box"><canvas id="catChart"></canvas></div><?php else: ?><div class="empty">Pa të dhëna</div><?php endif; ?></div></div>
</div>
<div class="row g-4 mb-4">
  <div class="col-xl-8"><div class="panel h-100"><div class="panel-title"><div><h5>Orët me më shumë trafik</h5><small>Ora e pikut: <b><?= $cur['cnt'] ? sprintf('%02d:00–%02d:00', $peak, $peak + 1) : '—' ?></b></small></div></div><div class="chart-box sm"><canvas id="hourChart"></canvas></div></div></div>
  <div class="col-xl-4"><div class="panel h-100"><div class="panel-title"><h5>Metodat e pagesës</h5></div><?php if ($byPay): ?><div class="chart-box sm"><canvas id="payChart"></canvas></div><?php else: ?><div class="empty">Pa të dhëna</div><?php endif; ?></div></div>
</div>
<div class="row g-4 mb-4">
  <div class="col-xl-7"><div class="panel flush h-100"><div class="p-3 px-4 panel-title mb-0"><h5>Top 10 produktet</h5></div>
    <div class="table-responsive"><table class="table"><thead><tr><th>#</th><th>Produkti</th><th class="text-end">Sasia</th><th class="text-end">Shitje</th><th class="text-end">Fitimi</th></tr></thead><tbody>
    <?php foreach ($topP as $i => $p): ?><tr><td><span class="rank <?= $i < 3 ? 'r' . ($i + 1) : '' ?>"><?= $i + 1 ?></span></td><td class="fw-semibold"><?= e($p['name']) ?></td><td class="text-end"><?= (int)$p['qty'] ?></td><td class="text-end"><?= money($p['rev']) ?></td><td class="text-end text-success fw-bold"><?= money($p['profit']) ?></td></tr>
    <?php endforeach; if (!$topP): ?><tr><td colspan="5"><div class="empty">Pa të dhëna</div></td></tr><?php endif; ?></tbody></table></div></div></div>
  <div class="col-xl-5"><div class="panel mb-4"><div class="panel-title"><h5>Performanca e shitësve</h5></div>
    <?php $mx = $bySeller ? max(array_column($bySeller, 'rev')) : 1; foreach ($bySeller as $s): ?>
      <div class="mb-3"><div class="d-flex justify-content-between"><b><?= e($s['name']) ?></b><span class="text-muted small"><?= (int)$s['n'] ?> shitje · <?= money($s['rev']) ?></span></div><div class="progress mt-1"><div class="progress-bar" style="width:<?= $s['rev'] / $mx * 100 ?>%;background:var(--grad)"></div></div></div>
    <?php endforeach; if (!$bySeller) echo '<div class="empty">Pa të dhëna</div>'; ?></div>
    <div class="panel"><div class="panel-title"><h5>Klientët kryesorë</h5></div>
    <?php foreach ($topC as $c): ?><div class="stat-row"><a href="customers.php?id=<?= (int)$c['customer_id'] ?>"><?= e($c['name']) ?></a><b><?= money($c['rev']) ?> <small class="text-muted">(<?= (int)$c['n'] ?>)</small></b></div><?php endforeach; if (!$topC) echo '<div class="empty">Pa të dhëna</div>'; ?></div></div>
</div>
<script>window.REP = <?= json_js(['daily' => $daily, 'cat' => $byCat, 'hours' => $hrs, 'hourRev' => $hrRev, 'pay' => array_map(fn($p) => ['m' => pay_label($p['m']), 'rev' => (float)$p['rev']], $byPay)]) ?>;</script>
<?php $page_scripts = ['assets/reports.js']; require __DIR__ . '/includes/footer.php'; ?>
