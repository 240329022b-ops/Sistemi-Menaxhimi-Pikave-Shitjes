<?php
require_once __DIR__ . '/includes/functions.php';
require_role(['ADMIN', 'MANAGER']);
$store = store_id(); $pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? ''; $id = (int)($_POST['category_id'] ?? 0);
    try {
        if ($action === 'save') {
            $name = trim($_POST['name'] ?? ''); $color = $_POST['color'] ?? '#6366f1';
            if ($name === '' || mb_strlen($name) > 100) throw new Exception('Emri i kategorisë është i detyrueshëm.');
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) $color = '#6366f1';
            try {
                if ($id) { $pdo->prepare("UPDATE categories SET name=?,color=? WHERE category_id=?")->execute([$name, $color, $id]); flash('Kategoria u përditësua.'); }
                else { $pdo->prepare("INSERT INTO categories(name,color) VALUES(?,?)")->execute([$name, $color]); flash('Kategoria u shtua.'); }
                log_activity($id ? 'CATEGORY_UPDATE' : 'CATEGORY_CREATE', "Kategoria «$name»");
            } catch (PDOException $ex) { if ($ex->getCode() === '23000') throw new Exception('Ekziston tashmë një kategori me këtë emër.'); throw $ex; }
        } elseif ($action === 'delete') {
            $c = $pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id=?"); $c->execute([$id]);
            if ($c->fetchColumn() > 0) throw new Exception('Kategoria ka produkte. Zhvendosi ose fshiji ato së pari.');
            $pdo->prepare("DELETE FROM categories WHERE category_id=?")->execute([$id]);
            log_activity('CATEGORY_DELETE', "Kategoria #$id u fshi"); flash('Kategoria u fshi.');
        }
    } catch (Throwable $ex) { flash($ex->getMessage(), 'danger'); }
    redirect('categories.php');
}
$q = $pdo->prepare("SELECT c.*, COUNT(p.product_id) n, COALESCE(SUM(p.stock_quantity*p.cost_price),0) val,
    (SELECT COALESCE(SUM(si.subtotal),0) FROM sale_items si JOIN sales s ON s.sale_id=si.sale_id JOIN products p2 ON p2.product_id=si.product_id
      WHERE p2.category_id=c.category_id AND s.status='COMPLETED' AND s.store_id=? AND s.sale_date>=?) rev30
    FROM categories c LEFT JOIN products p ON p.category_id=c.category_id AND p.store_id=? GROUP BY c.category_id ORDER BY c.name");
$q->execute([$store, date('Y-m-d', strtotime('-29 day')) . ' 00:00:00', $store]); $cats = $q->fetchAll();

$page_title = 'Kategoritë'; $active = 'categories';
require __DIR__ . '/includes/header.php';
page_head('Kategoritë', 'Organizo produktet në grupe me ngjyra', '<button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#catModal" data-reset data-title="Kategori e re"><i class="bi bi-plus-lg me-1"></i>Kategori e re</button>');
?>
<div class="row g-3">
<?php foreach ($cats as $c): ?>
  <div class="col-md-6 col-xl-4"><div class="cat-card" style="--c:<?= e($c['color']) ?>">
    <div class="d-flex justify-content-between align-items-start">
      <div class="d-flex gap-3 align-items-center"><span class="tile" style="background:<?= e($c['color']) ?>;width:48px;height:48px"><i class="bi bi-tag-fill"></i></span><div><h5 class="fw-bold mb-0"><?= e($c['name']) ?></h5><small class="text-muted"><?= (int)$c['n'] ?> produkte</small></div></div>
      <div class="d-flex gap-1">
        <button class="btn btn-light btn-icon" data-bs-toggle="modal" data-bs-target="#catModal" data-fill="<?= e(json_encode(['category_id' => $c['category_id'], 'name' => $c['name'], 'color' => $c['color']])) ?>" data-title="Ndrysho kategorinë"><i class="bi bi-pencil"></i></button>
        <form method="post" data-confirm="Të fshihet kategoria «<?= e($c['name']) ?>»?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="category_id" value="<?= (int)$c['category_id'] ?>"><button class="btn btn-light btn-icon text-danger"><i class="bi bi-trash3"></i></button></form>
      </div></div>
    <hr><div class="stat-row"><span>Vlera e stokut</span><b><?= money($c['val']) ?></b></div><div class="stat-row"><span>Shitje (30 ditë)</span><b><?= money($c['rev30']) ?></b></div>
    <a class="btn btn-soft btn-sm mt-3 w-100" href="products.php?cat=<?= (int)$c['category_id'] ?>">Shiko produktet</a>
  </div></div>
<?php endforeach; if (!$cats): ?><div class="col-12"><div class="panel empty"><i class="bi bi-tags"></i>Nuk ka kategori.</div></div><?php endif; ?>
</div>
<div class="modal fade" id="catModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-sm"><form class="modal-content" method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="category_id" value="">
  <div class="modal-header"><h5 class="modal-title">Kategori e re</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><label class="form-label">Emri *</label><input class="form-control mb-3" name="name" required maxlength="100"><label class="form-label">Ngjyra</label><input type="color" class="form-control form-control-color w-100" name="color" value="#6366f1" data-default="#6366f1"></div>
  <div class="modal-footer"><button class="btn btn-primary w-100">Ruaj</button></div>
</form></div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
