<?php
require_once __DIR__ . '/includes/functions.php';
require_role(['ADMIN']);
$pdo = db(); $me = current_user(); $store = store_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? ''; $id = (int)($_POST['user_id'] ?? 0);
    try {
        if ($action === 'save') {
            $name = trim($_POST['name'] ?? ''); $email = mb_strtolower(trim($_POST['email'] ?? '')); $phone = trim($_POST['phone'] ?? '');
            $role = $_POST['role'] ?? 'SELLER'; $pw = (string)($_POST['password'] ?? ''); $active = isset($_POST['is_active']) ? 1 : 0;
            if ($name === '') throw new Exception('Emri është i detyrueshëm.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new Exception('Email-i nuk është valid.');
            if (!in_array($role, ['ADMIN', 'MANAGER', 'SELLER'], true)) throw new Exception('Roli nuk është valid.');
            if ($id === (int)$me['user_id']) { $role = $me['role']; $active = 1; }   // nuk mund ta ndryshosh veten
            try {
                if ($id) {
                    if ($pw !== '') {
                        if (strlen($pw) < 8) throw new Exception('Fjalëkalimi duhet të ketë të paktën 8 karaktere.');
                        $pdo->prepare("UPDATE users SET password_hash=? WHERE user_id=?")->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
                    }
                    $pdo->prepare("UPDATE users SET name=?,email=?,phone=?,role=?,is_active=? WHERE user_id=?")->execute([$name, $email, $phone ?: null, $role, $active, $id]);
                    flash('Përdoruesi u përditësua.');
                } else {
                    if (strlen($pw) < 8) throw new Exception('Fjalëkalimi duhet të ketë të paktën 8 karaktere.');
                    $pdo->prepare("INSERT INTO users(name,email,phone,password_hash,role,store_id,is_active) VALUES(?,?,?,?,?,?,?)")->execute([$name, $email, $phone ?: null, password_hash($pw, PASSWORD_DEFAULT), $role, $store, $active]);
                    flash('Përdoruesi u krijua.');
                }
                log_activity($id ? 'USER_UPDATE' : 'USER_CREATE', "Përdoruesi «$name» ($role)");
            } catch (PDOException $ex) { if ($ex->getCode() === '23000') throw new Exception('Ky email përdoret tashmë.'); throw $ex; }
        } elseif ($action === 'delete') {
            if ($id === (int)$me['user_id']) throw new Exception('Nuk mund ta fshish llogarinë tënde.');
            $c = $pdo->prepare("SELECT COUNT(*) FROM sales WHERE user_id=?"); $c->execute([$id]);
            if ($c->fetchColumn() > 0) throw new Exception('Ky përdorues ka shitje të regjistruara. Çaktivizoje në vend që ta fshish.');
            $pdo->prepare("DELETE FROM users WHERE user_id=?")->execute([$id]);
            log_activity('USER_DELETE', "Përdoruesi #$id u fshi"); flash('Përdoruesi u fshi.');
        }
    } catch (Throwable $ex) { flash($ex->getMessage(), 'danger'); }
    redirect('users.php');
}
$rows = $pdo->query("SELECT u.*, (SELECT COUNT(*) FROM sales WHERE user_id=u.user_id AND status='COMPLETED') n, (SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE user_id=u.user_id AND status='COMPLETED') rev FROM users u ORDER BY FIELD(u.role,'ADMIN','MANAGER','SELLER'), u.name")->fetchAll();
$page_title = 'Përdoruesit'; $active = 'users';
require __DIR__ . '/includes/header.php';
page_head('Përdoruesit', 'Menaxho llogaritë dhe rolet e stafit', '<button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#userModal" data-reset data-title="Përdorues i ri"><i class="bi bi-person-plus me-1"></i>Përdorues i ri</button>');
$roleCls = ['ADMIN' => 'danger', 'MANAGER' => 'warning', 'SELLER' => 'info'];
?>
<div class="panel flush"><div class="table-responsive"><table class="table table-hover"><thead><tr><th>Përdoruesi</th><th>Roli</th><th>Statusi</th><th>Hyrja e fundit</th><th class="text-end">Shitje</th><th class="text-end">Veprime</th></tr></thead><tbody>
<?php foreach ($rows as $r): $fill = ['user_id' => $r['user_id'], 'name' => $r['name'], 'email' => $r['email'], 'phone' => $r['phone'], 'role' => $r['role'], 'is_active' => $r['is_active'], 'password' => '']; ?>
<tr class="<?= $r['is_active'] ? '' : 'opacity-50' ?>"><td><div class="prod-cell"><span class="avatar sm"><?= e(initials($r['name'])) ?></span><div><b><?= e($r['name']) ?></b><?= (int)$r['user_id'] === (int)$me['user_id'] ? ' <span class="badge-soft brand">Ti</span>' : '' ?><div class="small text-muted"><?= e($r['email']) ?></div></div></div></td>
  <td><span class="badge-soft <?= $roleCls[$r['role']] ?>"><?= e(role_label($r['role'])) ?></span></td>
  <td><?= $r['is_active'] ? '<span class="badge-soft success">Aktiv</span>' : '<span class="badge-soft secondary">Çaktivizuar</span>' ?></td>
  <td><?= fmt_dt($r['last_login']) ?></td><td class="text-end"><b><?= (int)$r['n'] ?></b> <small class="text-muted">· <?= money($r['rev']) ?></small></td>
  <td class="text-end text-nowrap"><button class="btn btn-light btn-icon" data-bs-toggle="modal" data-bs-target="#userModal" data-fill="<?= e(json_encode($fill)) ?>" data-title="Ndrysho përdoruesin"><i class="bi bi-pencil"></i></button>
    <?php if ((int)$r['user_id'] !== (int)$me['user_id']): ?><form method="post" class="d-inline" data-confirm="Të fshihet përdoruesi «<?= e($r['name']) ?>»?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="user_id" value="<?= (int)$r['user_id'] ?>"><button class="btn btn-light btn-icon text-danger"><i class="bi bi-trash3"></i></button></form><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<div class="modal fade" id="userModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post" autocomplete="off">
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="user_id" value="">
  <div class="modal-header"><h5 class="modal-title">Përdorues i ri</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><div class="row g-3">
    <div class="col-12"><label class="form-label">Emri i plotë *</label><input class="form-control" name="name" required></div>
    <div class="col-md-7"><label class="form-label">Email *</label><input type="email" class="form-control" name="email" required></div>
    <div class="col-md-5"><label class="form-label">Telefoni</label><input class="form-control" name="phone"></div>
    <div class="col-md-6"><label class="form-label">Roli</label><select class="form-select" name="role"><option value="SELLER">Shitës</option><option value="MANAGER">Menaxher</option><option value="ADMIN">Administrator</option></select></div>
    <div class="col-md-6"><label class="form-label">Fjalëkalimi <small>(bosh = pa ndryshim)</small></label><input type="password" class="form-control" name="password" minlength="8" autocomplete="new-password"></div>
    <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" id="uActive" checked><label class="form-check-label" for="uActive">Llogari aktive</label></div></div>
  </div></div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Anulo</button><button class="btn btn-primary px-4">Ruaj</button></div>
</form></div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
