<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$store = store_id(); $pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? ''; $id = (int)($_POST['customer_id'] ?? 0);
    try {
        if ($action === 'save') {
            $name = trim($_POST['name'] ?? ''); $email = trim($_POST['email'] ?? ''); $phone = trim($_POST['phone'] ?? '');
            if ($name === '') throw new Exception('Emri i klientit është i detyrueshëm.');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new Exception('Email-i nuk është valid.');
            if ($id) { $pdo->prepare("UPDATE customers SET name=?,phone=?,email=? WHERE customer_id=? AND store_id=?")->execute([$name, $phone ?: null, $email ?: null, $id, $store]); flash('Klienti u përditësua.'); }
            else { $pdo->prepare("INSERT INTO customers(name,phone,email,store_id) VALUES(?,?,?,?)")->execute([$name, $phone ?: null, $email ?: null, $store]); flash('Klienti u shtua.'); }
            log_activity($id ? 'CUSTOMER_UPDATE' : 'CUSTOMER_CREATE', "Klienti «$name»");
        } elseif ($action === 'delete') {
            if (!is_manager()) throw new Exception('Nuk keni leje për ta fshirë klientin.');
            $pdo->prepare("DELETE FROM customers WHERE customer_id=? AND store_id=?")->execute([$id, $store]);
            log_activity('CUSTOMER_DELETE', "Klienti #$id u fshi"); flash('Klienti u fshi (shitjet mbeten të regjistruara).');
            redirect('customers.php');
        } elseif ($action === 'points') {
            if (!is_manager()) throw new Exception('Nuk keni leje.');
            $delta = (int)($_POST['delta'] ?? 0);
            $pdo->prepare("UPDATE customers SET loyalty_points=GREATEST(0,loyalty_points+?) WHERE customer_id=? AND store_id=?")->execute([$delta, $id, $store]);
            log_activity('LOYALTY_ADJUST', "Pikë klienti #$id: $delta"); flash('Pikët u përditësuan.');
        }
    } catch (Throwable $ex) { flash($ex->getMessage(), 'danger'); }
    redirect('customers.php' . (($_POST['stay'] ?? '') ? '?id=' . $id : ''));
}

/* ---------- Detaje klienti ---------- */
$detailId = (int)($_GET['id'] ?? 0);
if ($detailId) {
    $c = $pdo->prepare("SELECT * FROM customers WHERE customer_id=? AND store_id=?"); $c->execute([$detailId, $store]); $cust = $c->fetch();
    if (!$cust) { flash('Klienti nuk u gjet.', 'danger'); redirect('customers.php'); }
    $h = $pdo->prepare("SELECT sale_id,receipt_no,sale_date,total_amount,payment_method,status,points_earned,points_used FROM sales WHERE customer_id=? ORDER BY sale_date DESC LIMIT 50");
    $h->execute([$detailId]); $hist = $h->fetchAll();
    $n = count(array_filter($hist, fn($x) => $x['status'] === 'COMPLETED'));
    $tp = $pdo->prepare("SELECT si.product_name,SUM(si.quantity) q FROM sale_items si JOIN sales s ON s.sale_id=si.sale_id WHERE s.customer_id=? AND s.status='COMPLETED' GROUP BY si.product_id,si.product_name ORDER BY q DESC LIMIT 5");
    $tp->execute([$detailId]); $favs = $tp->fetchAll();
    $page_title = $cust['name']; $active = 'customers';
    require __DIR__ . '/includes/header.php';
    page_head($cust['name'], 'Klient që nga ' . fmt_date($cust['created_at']), '<a class="btn btn-light" href="customers.php"><i class="bi bi-arrow-left me-1"></i>Kthehu</a>');
    $tier = $cust['total_spent'] >= 500 ? ['Platinum', 'brand'] : ($cust['total_spent'] >= 200 ? ['Gold', 'warning'] : ($cust['total_spent'] >= 50 ? ['Silver', 'secondary'] : ['Anëtar', 'info']));
    ?>
    <div class="row g-4">
      <div class="col-lg-4">
        <div class="panel text-center mb-3"><span class="avatar lg mx-auto mb-3"><?= e(initials($cust['name'])) ?></span><h4 class="fw-bold mb-1"><?= e($cust['name']) ?></h4>
          <span class="badge-soft <?= $tier[1] ?>"><i class="bi bi-award-fill"></i> <?= $tier[0] ?></span>
          <div class="mt-3 text-muted"><?= $cust['phone'] ? '<div><i class="bi bi-telephone me-2"></i>' . e($cust['phone']) . '</div>' : '' ?><?= $cust['email'] ? '<div><i class="bi bi-envelope me-2"></i>' . e($cust['email']) . '</div>' : '' ?></div></div>
        <div class="panel mb-3"><div class="stat-row"><span>Pikë besnikërie</span><b class="text-primary fs-5"><?= (int)$cust['loyalty_points'] ?></b></div>
          <div class="stat-row"><span>Vlera e pikëve</span><b><?= money($cust['loyalty_points'] * (float)setting('loyalty_redeem_value', 0.05)) ?></b></div>
          <div class="stat-row"><span>Shpenzuar gjithsej</span><b><?= money($cust['total_spent']) ?></b></div>
          <div class="stat-row"><span>Blerje</span><b><?= $n ?></b></div>
          <div class="stat-row"><span>Shporta mesatare</span><b><?= money($n ? $cust['total_spent'] / $n : 0) ?></b></div>
          <?php if (is_manager()): ?><form method="post" class="d-flex gap-2 mt-3"><?= csrf_field() ?><input type="hidden" name="action" value="points"><input type="hidden" name="customer_id" value="<?= $detailId ?>"><input type="hidden" name="stay" value="1"><input type="number" name="delta" class="form-control form-control-sm" placeholder="± pikë" required><button class="btn btn-soft btn-sm text-nowrap">Rregullo</button></form><?php endif; ?></div>
        <?php if ($favs): ?><div class="panel"><h6 class="fw-bold mb-3">Produktet e preferuara</h6><?php foreach ($favs as $f): ?><div class="stat-row"><span><?= e($f['product_name']) ?></span><b><?= (int)$f['q'] ?>×</b></div><?php endforeach; ?></div><?php endif; ?>
      </div>
      <div class="col-lg-8"><div class="panel flush"><div class="p-3 px-4 panel-title mb-0"><h5>Historiku i blerjeve</h5></div>
        <div class="table-responsive"><table class="table table-hover"><thead><tr><th>Fatura</th><th>Data</th><th>Pagesa</th><th>Pikë</th><th class="text-end">Totali</th><th></th></tr></thead><tbody>
        <?php foreach ($hist as $r): ?><tr><td><a class="fw-bold" href="sale_view.php?id=<?= (int)$r['sale_id'] ?>"><?= e($r['receipt_no']) ?></a></td><td><?= fmt_dt($r['sale_date']) ?></td><td><?= e(pay_label($r['payment_method'])) ?></td>
          <td><span class="text-success">+<?= (int)$r['points_earned'] ?></span><?= $r['points_used'] ? ' <span class="text-danger">−' . (int)$r['points_used'] . '</span>' : '' ?></td><td class="text-end fw-bold"><?= money($r['total_amount']) ?></td>
          <td><?= $r['status'] === 'REFUNDED' ? '<span class="badge-soft danger">Rimbursuar</span>' : '' ?></td></tr><?php endforeach; if (!$hist): ?><tr><td colspan="6"><div class="empty"><i class="bi bi-bag"></i>Ky klient nuk ka blerje ende.</div></td></tr><?php endif; ?>
        </tbody></table></div></div></div>
    </div>
    <?php require __DIR__ . '/includes/footer.php'; exit;
}

/* ---------- Lista ---------- */
$qs = trim($_GET['q'] ?? ''); $sort = $_GET['sort'] ?? 'name';
$order = ['name' => 'c.name', 'spent' => 'c.total_spent DESC', 'points' => 'c.loyalty_points DESC', 'newest' => 'c.customer_id DESC'][$sort] ?? 'c.name';
$where = "c.store_id=?"; $params = [$store];
if ($qs !== '') { $where .= " AND (c.name LIKE ? OR c.phone LIKE ? OR c.email LIKE ?)"; array_push($params, "%$qs%", "%$qs%", "%$qs%"); }
$cnt = $pdo->prepare("SELECT COUNT(*) FROM customers c WHERE $where"); $cnt->execute($params);
$pg = paginate((int)$cnt->fetchColumn(), 12, (int)($_GET['page'] ?? 1));
$l = $pdo->prepare("SELECT c.*, (SELECT MAX(sale_date) FROM sales WHERE customer_id=c.customer_id) last_buy FROM customers c WHERE $where ORDER BY $order LIMIT {$pg['per']} OFFSET {$pg['offset']}");
$l->execute($params); $rows = $l->fetchAll();
$sq = $pdo->prepare("SELECT COUNT(*) n, COALESCE(SUM(total_spent),0) spent, COALESCE(SUM(loyalty_points),0) pts FROM customers WHERE store_id=?"); $sq->execute([$store]); $stat = $sq->fetch();

$page_title = 'Klientët'; $active = 'customers';
require __DIR__ . '/includes/header.php';
page_head('Klientët', 'Baza e klientëve dhe programi i besnikërisë', '<a class="btn btn-light" href="export.php?type=customers"><i class="bi bi-filetype-csv me-1"></i>Eksporto</a><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#custModal" data-reset data-title="Klient i ri"><i class="bi bi-person-plus me-1"></i>Klient i ri</button>');
?>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="kpi"><div class="kpi-label">Klientë gjithsej</div><div class="kpi-value"><?= (int)$stat['n'] ?></div></div></div>
  <div class="col-md-4"><div class="kpi"><div class="kpi-label">Shpenzime të klientëve</div><div class="kpi-value"><?= money($stat['spent']) ?></div></div></div>
  <div class="col-md-4"><div class="kpi"><div class="kpi-label">Pikë aktive</div><div class="kpi-value"><?= number_format((int)$stat['pts']) ?></div></div></div>
</div>
<div class="panel flush">
  <form class="filter-bar" method="get">
    <div class="input-icon grow"><i class="bi bi-search"></i><input class="form-control" name="q" value="<?= e($qs) ?>" placeholder="Kërko emër, telefon ose email…"></div>
    <select class="form-select" name="sort"><?php foreach (['name' => 'Rendit: Emri', 'spent' => 'Rendit: Shpenzimet', 'points' => 'Rendit: Pikët', 'newest' => 'Rendit: Më të rinjtë'] as $k => $v): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
    <button class="btn btn-primary">Filtro</button><a class="btn btn-light" href="customers.php">Pastro</a>
  </form>
  <div class="table-responsive"><table class="table table-hover"><thead><tr><th>Klienti</th><th>Kontakti</th><th>Pikë</th><th class="text-end">Shpenzuar</th><th>Blerja e fundit</th><th class="text-end"></th></tr></thead><tbody>
  <?php foreach ($rows as $c): $fill = ['customer_id' => $c['customer_id'], 'name' => $c['name'], 'phone' => $c['phone'], 'email' => $c['email']]; ?>
    <tr><td><a class="prod-cell text-reset" href="customers.php?id=<?= (int)$c['customer_id'] ?>"><span class="avatar sm"><?= e(initials($c['name'])) ?></span><b><?= e($c['name']) ?></b></a></td>
      <td><div><?= e($c['phone'] ?: '—') ?></div><small class="text-muted"><?= e($c['email'] ?: '') ?></small></td>
      <td><span class="badge-soft brand"><i class="bi bi-stars"></i> <?= (int)$c['loyalty_points'] ?></span></td><td class="text-end fw-bold"><?= money($c['total_spent']) ?></td><td><?= $c['last_buy'] ? fmt_date($c['last_buy']) : '—' ?></td>
      <td class="text-end text-nowrap"><a class="btn btn-light btn-icon" href="customers.php?id=<?= (int)$c['customer_id'] ?>"><i class="bi bi-eye"></i></a>
        <button class="btn btn-light btn-icon" data-bs-toggle="modal" data-bs-target="#custModal" data-fill="<?= e(json_encode($fill)) ?>" data-title="Ndrysho klientin"><i class="bi bi-pencil"></i></button>
        <?php if (is_manager()): ?><form method="post" class="d-inline" data-confirm="Të fshihet klienti «<?= e($c['name']) ?>»?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="customer_id" value="<?= (int)$c['customer_id'] ?>"><button class="btn btn-light btn-icon text-danger"><i class="bi bi-trash3"></i></button></form><?php endif; ?></td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="6"><div class="empty"><i class="bi bi-people"></i>Asnjë klient nuk u gjet.</div></td></tr><?php endif; ?>
  </tbody></table></div><?= pagination_html($pg) ?>
</div>
<div class="modal fade" id="custModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="customer_id" value="">
  <div class="modal-header"><h5 class="modal-title">Klient i ri</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><div class="row g-3"><div class="col-12"><label class="form-label">Emri *</label><input class="form-control" name="name" required maxlength="150"></div>
    <div class="col-md-6"><label class="form-label">Telefoni</label><input class="form-control" name="phone"></div><div class="col-md-6"><label class="form-label">Email</label><input type="email" class="form-control" name="email"></div></div></div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Anulo</button><button class="btn btn-primary px-4">Ruaj</button></div>
</form></div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
