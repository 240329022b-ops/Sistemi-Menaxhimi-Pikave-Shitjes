<?php
require_once __DIR__ . '/includes/functions.php';
require_role(['ADMIN', 'MANAGER']);
$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? ''; $id = (int)($_POST['supplier_id'] ?? 0);
    try {
        if ($action === 'save') {
            $name = trim($_POST['name'] ?? ''); $email = trim($_POST['email'] ?? '');
            if ($name === '') throw new Exception('Emri i furnitorit është i detyrueshëm.');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new Exception('Email-i nuk është valid.');
            $vals = [$name, trim($_POST['contact_person'] ?? '') ?: null, trim($_POST['phone'] ?? '') ?: null, $email ?: null, trim($_POST['address'] ?? '') ?: null];
            if ($id) { $pdo->prepare("UPDATE suppliers SET name=?,contact_person=?,phone=?,email=?,address=? WHERE supplier_id=?")->execute([...$vals, $id]); flash('Furnitori u përditësua.'); }
            else { $pdo->prepare("INSERT INTO suppliers(name,contact_person,phone,email,address) VALUES(?,?,?,?,?)")->execute($vals); flash('Furnitori u shtua.'); }
            log_activity($id ? 'SUPPLIER_UPDATE' : 'SUPPLIER_CREATE', "Furnitori «$name»");
        } elseif ($action === 'delete') {
            $pdo->prepare("DELETE FROM suppliers WHERE supplier_id=?")->execute([$id]);
            log_activity('SUPPLIER_DELETE', "Furnitori #$id u fshi"); flash('Furnitori u fshi (produktet mbeten pa furnitor).');
        }
    } catch (Throwable $ex) { flash($ex->getMessage(), 'danger'); }
    redirect('suppliers.php');
}
$rows = $pdo->query("SELECT s.*, COUNT(p.product_id) n, SUM(p.is_active=1 AND p.stock_quantity<=p.min_stock) low FROM suppliers s LEFT JOIN products p ON p.supplier_id=s.supplier_id GROUP BY s.supplier_id ORDER BY s.name")->fetchAll();
$page_title = 'Furnitorët'; $active = 'suppliers';
require __DIR__ . '/includes/header.php';
page_head('Furnitorët', 'Kontaktet e furnitorëve dhe produktet që të sjellin', '<button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#supModal" data-reset data-title="Furnitor i ri"><i class="bi bi-plus-lg me-1"></i>Furnitor i ri</button>');
?>
<div class="row g-3">
<?php foreach ($rows as $s): ?>
  <div class="col-md-6 col-xl-4"><div class="panel h-100">
    <div class="d-flex justify-content-between"><div class="d-flex gap-3 align-items-center"><span class="avatar"><?= e(initials($s['name'])) ?></span><div><h5 class="fw-bold mb-0"><?= e($s['name']) ?></h5><small class="text-muted"><?= e($s['contact_person'] ?: 'Pa person kontakti') ?></small></div></div>
      <div class="d-flex gap-1 align-items-start">
        <button class="btn btn-light btn-icon" data-bs-toggle="modal" data-bs-target="#supModal" data-fill="<?= e(json_encode(['supplier_id' => $s['supplier_id'], 'name' => $s['name'], 'contact_person' => $s['contact_person'], 'phone' => $s['phone'], 'email' => $s['email'], 'address' => $s['address']])) ?>" data-title="Ndrysho furnitorin"><i class="bi bi-pencil"></i></button>
        <form method="post" data-confirm="Të fshihet furnitori «<?= e($s['name']) ?>»?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="supplier_id" value="<?= (int)$s['supplier_id'] ?>"><button class="btn btn-light btn-icon text-danger"><i class="bi bi-trash3"></i></button></form></div></div>
    <hr>
    <?php if ($s['phone']): ?><div class="mb-1"><i class="bi bi-telephone me-2 text-muted"></i><a href="tel:<?= e($s['phone']) ?>"><?= e($s['phone']) ?></a></div><?php endif; ?>
    <?php if ($s['email']): ?><div class="mb-1"><i class="bi bi-envelope me-2 text-muted"></i><a href="mailto:<?= e($s['email']) ?>"><?= e($s['email']) ?></a></div><?php endif; ?>
    <?php if ($s['address']): ?><div class="mb-1"><i class="bi bi-geo-alt me-2 text-muted"></i><?= e($s['address']) ?></div><?php endif; ?>
    <div class="d-flex gap-2 mt-3"><span class="badge-soft brand"><i class="bi bi-box-seam"></i> <?= (int)$s['n'] ?> produkte</span><?php if ($s['low']): ?><span class="badge-soft warning"><i class="bi bi-exclamation-triangle"></i> <?= (int)$s['low'] ?> për t'u furnizuar</span><?php endif; ?></div>
  </div></div>
<?php endforeach; if (!$rows): ?><div class="col-12"><div class="panel empty"><i class="bi bi-truck"></i>Nuk ka furnitorë ende.</div></div><?php endif; ?>
</div>
<div class="modal fade" id="supModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="supplier_id" value="">
  <div class="modal-header"><h5 class="modal-title">Furnitor i ri</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><div class="row g-3">
    <div class="col-12"><label class="form-label">Emri i kompanisë *</label><input class="form-control" name="name" required maxlength="150"></div>
    <div class="col-md-6"><label class="form-label">Personi i kontaktit</label><input class="form-control" name="contact_person"></div>
    <div class="col-md-6"><label class="form-label">Telefoni</label><input class="form-control" name="phone"></div>
    <div class="col-12"><label class="form-label">Email</label><input type="email" class="form-control" name="email"></div>
    <div class="col-12"><label class="form-label">Adresa</label><input class="form-control" name="address"></div></div></div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Anulo</button><button class="btn btn-primary px-4">Ruaj</button></div>
</form></div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
