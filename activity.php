<?php
require_once __DIR__ . '/includes/functions.php';
require_role(['ADMIN']);
$pdo = db();
$uid = (int)($_GET['user'] ?? 0); $qs = trim($_GET['q'] ?? '');
$where = ["1=1"]; $params = [];
if ($uid) { $where[] = "l.user_id=?"; $params[] = $uid; }
if ($qs !== '') { $where[] = "(l.action LIKE ? OR l.details LIKE ?)"; $params[] = "%$qs%"; $params[] = "%$qs%"; }
$W = implode(' AND ', $where);
$c = $pdo->prepare("SELECT COUNT(*) FROM activity_log l WHERE $W"); $c->execute($params);
$pg = paginate((int)$c->fetchColumn(), 25, (int)($_GET['page'] ?? 1));
$l = $pdo->prepare("SELECT l.*,u.name FROM activity_log l LEFT JOIN users u ON u.user_id=l.user_id WHERE $W ORDER BY l.created_at DESC, l.log_id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}");
$l->execute($params); $rows = $l->fetchAll();
$users = $pdo->query("SELECT user_id,name FROM users ORDER BY name")->fetchAll();
$icon = function ($a) { if (str_starts_with($a, 'LOGIN')) return ['bi-box-arrow-in-right', 'success']; if (str_starts_with($a, 'LOGOUT')) return ['bi-box-arrow-right', 'secondary'];
  if (str_contains($a, 'DELETE') || str_contains($a, 'REFUND')) return ['bi-trash3', 'danger']; if (str_starts_with($a, 'SALE')) return ['bi-receipt', 'brand']; if (str_starts_with($a, 'STOCK')) return ['bi-boxes', 'warning']; return ['bi-pencil-square', 'info']; };
$page_title = 'Regjistri i aktivitetit'; $active = 'activity';
require __DIR__ . '/includes/header.php';
page_head('Regjistri i aktivitetit', 'Auditim i veprimeve të rëndësishme në sistem');
?>
<div class="panel flush">
  <form class="filter-bar" method="get"><div class="input-icon grow"><i class="bi bi-search"></i><input class="form-control" name="q" value="<?= e($qs) ?>" placeholder="Kërko veprim ose detaje…"></div>
    <select class="form-select" name="user"><option value="0">Të gjithë përdoruesit</option><?php foreach ($users as $u): ?><option value="<?= $u['user_id'] ?>" <?= $uid == $u['user_id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option><?php endforeach; ?></select>
    <button class="btn btn-primary">Filtro</button><a class="btn btn-light" href="activity.php">Pastro</a></form>
  <div class="table-responsive"><table class="table table-hover"><thead><tr><th>Koha</th><th>Përdoruesi</th><th>Veprimi</th><th>Detaje</th><th>IP</th></tr></thead><tbody>
  <?php foreach ($rows as $r): [$ic, $cl] = $icon($r['action']); ?><tr><td class="text-nowrap"><?= fmt_dt($r['created_at']) ?></td><td><?= e($r['name'] ?: '—') ?></td><td><span class="badge-soft <?= $cl ?>"><i class="bi <?= $ic ?>"></i> <?= e($r['action']) ?></span></td><td><?= e($r['details']) ?></td><td class="text-muted small"><?= e($r['ip']) ?></td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="5"><div class="empty"><i class="bi bi-shield-check"></i>Asnjë regjistrim.</div></td></tr><?php endif; ?></tbody></table></div>
  <?= pagination_html($pg) ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
