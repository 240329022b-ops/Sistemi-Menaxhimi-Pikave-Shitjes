<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$me = current_user(); $pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        if (($_POST['action'] ?? '') === 'profile') {
            $name = trim($_POST['name'] ?? ''); if ($name === '') throw new Exception('Emri është i detyrueshëm.');
            $pdo->prepare("UPDATE users SET name=?, phone=? WHERE user_id=?")->execute([$name, trim($_POST['phone'] ?? '') ?: null, $me['user_id']]);
            log_activity('PROFILE_UPDATE', 'Profili u përditësua'); flash('Profili u ruajt.');
        } elseif (($_POST['action'] ?? '') === 'password') {
            $cur = (string)($_POST['current'] ?? ''); $new = (string)($_POST['new'] ?? ''); $new2 = (string)($_POST['new2'] ?? '');
            $h = $pdo->prepare("SELECT password_hash FROM users WHERE user_id=?"); $h->execute([$me['user_id']]);
            if (!password_verify($cur, (string)$h->fetchColumn())) throw new Exception('Fjalëkalimi aktual nuk është i saktë.');
            if (strlen($new) < 8) throw new Exception('Fjalëkalimi i ri duhet të ketë të paktën 8 karaktere.');
            if ($new !== $new2) throw new Exception('Fjalëkalimet e reja nuk përputhen.');
            $pdo->prepare("UPDATE users SET password_hash=? WHERE user_id=?")->execute([password_hash($new, PASSWORD_DEFAULT), $me['user_id']]);
            session_regenerate_id(true);
            log_activity('PASSWORD_CHANGE', 'Fjalëkalimi u ndryshua'); flash('Fjalëkalimi u ndryshua me sukses.');
        }
    } catch (Throwable $ex) { flash($ex->getMessage(), 'danger'); }
    redirect('profile.php');
}
$u = $pdo->prepare("SELECT * FROM users WHERE user_id=?"); $u->execute([$me['user_id']]); $u = $u->fetch();
$today = date('Y-m-d'); $sToday = sales_stats($today, $today, store_id(), (int)$me['user_id']); $sMonth = sales_stats(date('Y-m-01'), $today, store_id(), (int)$me['user_id']);
$page_title = 'Profili im'; $active = '';
require __DIR__ . '/includes/header.php';
page_head('Profili im', 'Të dhënat personale dhe siguria');
?>
<div class="row g-4">
  <div class="col-lg-4"><div class="panel text-center"><span class="avatar lg mx-auto mb-3"><?= e(initials($u['name'])) ?></span><h4 class="fw-bold mb-1"><?= e($u['name']) ?></h4><span class="badge-soft brand"><?= e(role_label($u['role'])) ?></span><div class="text-muted mt-2"><?= e($u['email']) ?></div><hr>
    <div class="stat-row"><span>Shitje sot</span><b><?= $sToday['cnt'] ?> · <?= money($sToday['revenue']) ?></b></div><div class="stat-row"><span>Shitje këtë muaj</span><b><?= $sMonth['cnt'] ?> · <?= money($sMonth['revenue']) ?></b></div>
    <div class="stat-row"><span>Hyrja e fundit</span><b><?= fmt_dt($u['last_login']) ?></b></div><div class="stat-row"><span>Anëtar që nga</span><b><?= fmt_date($u['created_at']) ?></b></div></div></div>
  <div class="col-lg-8">
    <div class="panel mb-4"><h5 class="fw-bold mb-3">Të dhënat personale</h5><form method="post" class="row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="profile">
      <div class="col-md-6"><label class="form-label">Emri</label><input class="form-control" name="name" value="<?= e($u['name']) ?>" required></div>
      <div class="col-md-6"><label class="form-label">Telefoni</label><input class="form-control" name="phone" value="<?= e($u['phone']) ?>"></div>
      <div class="col-12"><button class="btn btn-primary">Ruaj ndryshimet</button></div></form></div>
    <div class="panel"><h5 class="fw-bold mb-3">Ndrysho fjalëkalimin</h5><form method="post" class="row g-3" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="password">
      <div class="col-12"><label class="form-label">Fjalëkalimi aktual</label><input type="password" class="form-control" name="current" required></div>
      <div class="col-md-6"><label class="form-label">Fjalëkalimi i ri (min. 8)</label><input type="password" class="form-control" name="new" minlength="8" required></div>
      <div class="col-md-6"><label class="form-label">Përsërite</label><input type="password" class="form-control" name="new2" minlength="8" required></div>
      <div class="col-12"><button class="btn btn-primary">Ndrysho fjalëkalimin</button></div></form></div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
