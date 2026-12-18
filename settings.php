<?php
require_once __DIR__ . '/includes/functions.php';
require_role(['ADMIN']);
$pdo = db(); $store = store_id();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $biz = trim($_POST['business_name'] ?? ''); if ($biz === '') throw new Exception('Emri i biznesit është i detyrueshëm.');
        $cur = trim($_POST['currency'] ?? '€'); if ($cur === '' || mb_strlen($cur) > 5) throw new Exception('Monedha nuk është valide (maks. 5 karaktere).');
        $tax = (float)($_POST['tax_rate'] ?? 0); $lr = (float)($_POST['loyalty_rate'] ?? 0); $rv = (float)($_POST['loyalty_redeem_value'] ?? 0.05);
        $goal = (float)($_POST['daily_goal'] ?? 0); $maxd = (float)($_POST['max_seller_discount'] ?? 10);
        if ($tax < 0 || $tax > 100) throw new Exception('TVSH duhet të jetë mes 0 dhe 100.');
        if ($maxd < 0 || $maxd > 100) throw new Exception('Zbritja maksimale duhet të jetë mes 0 dhe 100.');
        if ($lr < 0 || $goal < 0) throw new Exception('Vlerat nuk mund të jenë negative.');
        if ($rv < 0.01) throw new Exception('Vlera e një pike duhet të jetë të paktën 0.01.');
        foreach (['business_name' => $biz, 'currency' => $cur, 'tax_rate' => (string)$tax, 'loyalty_rate' => (string)$lr, 'loyalty_redeem_value' => (string)$rv,
                  'daily_goal' => (string)$goal, 'max_seller_discount' => (string)$maxd, 'receipt_footer' => mb_substr(trim($_POST['receipt_footer'] ?? ''), 0, 200)] as $k => $v) save_setting($k, $v);
        $pdo->prepare("UPDATE stores SET name=?,address=?,phone=? WHERE store_id=?")->execute([$biz, trim($_POST['address'] ?? '') ?: null, trim($_POST['phone'] ?? '') ?: null, $store]);
        log_activity('SETTINGS', 'Cilësimet u përditësuan'); flash('Cilësimet u ruajtën.');
    } catch (Throwable $ex) { flash($ex->getMessage(), 'danger'); }
    redirect('settings.php');
}
$st = $pdo->prepare("SELECT * FROM stores WHERE store_id=?"); $st->execute([$store]); $s = $st->fetch();
$page_title = 'Cilësimet'; $active = 'settings';
require __DIR__ . '/includes/header.php';
page_head('Cilësimet', 'Konfigurimi i biznesit, taksave dhe programit të besnikërisë');
?>
<form method="post" class="row g-4"><?= csrf_field() ?>
  <div class="col-lg-6"><div class="panel h-100"><h5 class="fw-bold mb-3"><i class="bi bi-shop me-2 text-primary"></i>Biznesi</h5><div class="row g-3">
    <div class="col-12"><label class="form-label">Emri i biznesit</label><input class="form-control" name="business_name" value="<?= e(setting('business_name')) ?>" required></div>
    <div class="col-12"><label class="form-label">Adresa</label><input class="form-control" name="address" value="<?= e($s['address']) ?>"></div>
    <div class="col-md-6"><label class="form-label">Telefoni</label><input class="form-control" name="phone" value="<?= e($s['phone']) ?>"></div>
    <div class="col-md-6"><label class="form-label">Simboli i monedhës</label><input class="form-control" name="currency" value="<?= e(setting('currency', '€')) ?>" maxlength="5"></div>
    <div class="col-12"><label class="form-label">Mesazhi në fund të faturës</label><textarea class="form-control" name="receipt_footer" rows="2" maxlength="200"><?= e(setting('receipt_footer')) ?></textarea></div></div></div></div>
  <div class="col-lg-6"><div class="panel h-100"><h5 class="fw-bold mb-3"><i class="bi bi-percent me-2 text-primary"></i>Shitjet dhe taksat</h5><div class="row g-3">
    <div class="col-md-6"><label class="form-label">TVSH (%)</label><input type="number" step="0.01" min="0" max="100" class="form-control" name="tax_rate" value="<?= e(setting('tax_rate', 0)) ?>"><small class="text-muted">Shtohet mbi çmimet. 0 = pa TVSH.</small></div>
    <div class="col-md-6"><label class="form-label">Zbritja maks. e shitësit (%)</label><input type="number" step="0.01" min="0" max="100" class="form-control" name="max_seller_discount" value="<?= e(setting('max_seller_discount', 10)) ?>"></div>
    <div class="col-12"><label class="form-label">Objektivi ditor i shitjeve</label><input type="number" step="0.01" min="0" class="form-control" name="daily_goal" value="<?= e(setting('daily_goal', 0)) ?>"><small class="text-muted">Shfaqet si shirit progresi në Dashboard. 0 = i fshehur.</small></div></div>
    <hr><h5 class="fw-bold mb-3"><i class="bi bi-stars me-2 text-primary"></i>Programi i besnikërisë</h5><div class="row g-3">
    <div class="col-md-6"><label class="form-label">Pikë për çdo 1 <?= e(setting('currency', '€')) ?> të shpenzuar</label><input type="number" step="0.01" min="0" class="form-control" name="loyalty_rate" value="<?= e(setting('loyalty_rate', 1)) ?>"></div>
    <div class="col-md-6"><label class="form-label">Vlera e 1 pike (<?= e(setting('currency', '€')) ?>)</label><input type="number" step="0.01" min="0.01" class="form-control" name="loyalty_redeem_value" value="<?= e(setting('loyalty_redeem_value', 0.05)) ?>"></div></div></div></div>
  <div class="col-12"><button class="btn btn-primary btn-lg px-5"><i class="bi bi-check2-circle me-2"></i>Ruaj cilësimet</button></div>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
