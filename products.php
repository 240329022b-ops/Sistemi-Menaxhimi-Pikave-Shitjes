<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$store = store_id(); $u = current_user(); $canEdit = is_manager(); $pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!$canEdit) { flash('Nuk keni leje për këtë veprim.', 'danger'); redirect('products.php'); }
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save') {
            $id = (int)($_POST['product_id'] ?? 0);
            $name = trim($_POST['name'] ?? ''); $sku = trim($_POST['sku'] ?? '');
            $price = (float)($_POST['price'] ?? 0); $cost = (float)($_POST['cost_price'] ?? 0);
            $min = max(0, (int)($_POST['min_stock'] ?? 0)); $stock = max(0, (int)($_POST['stock_quantity'] ?? 0));
            $cat = (int)($_POST['category_id'] ?? 0); $sup = (int)($_POST['supplier_id'] ?? 0); $active = isset($_POST['is_active']) ? 1 : 0;
            if ($name === '' || mb_strlen($name) > 150) throw new Exception('Emri i produktit është i detyrueshëm.');
            if ($price < 0 || $cost < 0) throw new Exception('Çmimet nuk mund të jenë negative.');
            $c = $pdo->prepare("SELECT 1 FROM categories WHERE category_id=?"); $c->execute([$cat]);
            if (!$c->fetchColumn()) throw new Exception('Zgjidh një kategori të vlefshme.');
            try {
                if ($id) {
                    $pdo->prepare("UPDATE products SET name=?,sku=?,price=?,cost_price=?,min_stock=?,category_id=?,supplier_id=?,is_active=? WHERE product_id=? AND store_id=?")
                        ->execute([$name, $sku ?: null, $price, $cost, $min, $cat, $sup ?: null, $active, $id, $store]);
                    log_activity('PRODUCT_UPDATE', "Produkti «$name» u përditësua"); flash('Produkti u përditësua.');
                } else {
                    $pdo->beginTransaction();
                    $pdo->prepare("INSERT INTO products(name,sku,price,cost_price,stock_quantity,min_stock,category_id,supplier_id,store_id,is_active) VALUES(?,?,?,?,0,?,?,?,?,?)")
                        ->execute([$name, $sku ?: null, $price, $cost, $min, $cat, $sup ?: null, $store, $active]);
                    $newId = (int)$pdo->lastInsertId();
                    if ($stock > 0) adjust_stock($newId, $stock, 'INITIAL', 'Stoku fillestar', (int)$u['user_id'], $store);
                    $pdo->commit();
                    log_activity('PRODUCT_CREATE', "Produkti «$name» u shtua"); flash('Produkti u shtua me sukses.');
                }
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if ($ex->getCode() === '23000') throw new Exception('Ky barkod/SKU ekziston tashmë te një produkt tjetër.');
                throw $ex;
            }
        } elseif ($action === 'adjust') {
            $id = (int)($_POST['product_id'] ?? 0); $mode = $_POST['mode'] ?? 'RESTOCK'; $qty = (int)($_POST['quantity'] ?? 0); $note = trim($_POST['note'] ?? '');
            $cur = $pdo->prepare("SELECT name,stock_quantity FROM products WHERE product_id=? AND store_id=?"); $cur->execute([$id, $store]); $p = $cur->fetch();
            if (!$p) throw new Exception('Produkti nuk u gjet.');
            if ($mode === 'RESTOCK') { if ($qty < 1) throw new Exception('Sasia duhet të jetë të paktën 1.'); $delta = $qty; $type = 'RESTOCK'; $note = $note ?: 'Furnizim'; }
            elseif ($mode === 'REMOVE') { if ($qty < 1) throw new Exception('Sasia duhet të jetë të paktën 1.'); $delta = -$qty; $type = 'ADJUSTMENT'; $note = $note ?: 'Zbritje manuale (humbje/dëmtim)'; }
            elseif ($mode === 'SET') { if ($qty < 0) throw new Exception('Sasia nuk mund të jetë negative.'); $delta = $qty - (int)$p['stock_quantity']; $type = 'ADJUSTMENT'; $note = $note ?: 'Numërim fizik (inventarizim)'; }
            else throw new Exception('Veprim i panjohur.');
            if ($delta === 0) throw new Exception('Nuk ka ndryshim në stok.');
            $new = adjust_stock($id, $delta, $type, $note, (int)$u['user_id'], $store);
            log_activity('STOCK_' . $type, $p['name'] . ' ' . ($delta > 0 ? '+' : '') . $delta . ' → ' . $new);
            flash('Stoku i «' . $p['name'] . '» tani është ' . $new . ' copë.');
        } elseif ($action === 'delete') {
            $id = (int)($_POST['product_id'] ?? 0);
            $c = $pdo->prepare("SELECT COUNT(*) FROM sale_items WHERE product_id=?"); $c->execute([$id]);
            if ($c->fetchColumn() > 0) throw new Exception('Ky produkt ka shitje të regjistruara dhe nuk fshihet. Çaktivizoje në vend të kësaj.');
            $pdo->prepare("DELETE FROM products WHERE product_id=? AND store_id=?")->execute([$id, $store]);
            log_activity('PRODUCT_DELETE', "Produkti #$id u fshi"); flash('Produkti u fshi.');
        } elseif ($action === 'toggle') {
            $id = (int)($_POST['product_id'] ?? 0);
            $pdo->prepare("UPDATE products SET is_active=1-is_active WHERE product_id=? AND store_id=?")->execute([$id, $store]);
            flash('Statusi i produktit u ndryshua.');
        } elseif ($action === 'import') {
            if (empty($_FILES['csv']['tmp_name']) || $_FILES['csv']['error'] !== UPLOAD_ERR_OK) throw new Exception('Zgjidh një skedar CSV.');
            $fh = fopen($_FILES['csv']['tmp_name'], 'r');
            $first = fgets($fh); rewind($fh);
            $delim = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';
            $head = fgetcsv($fh, 0, $delim);
            if (!$head) throw new Exception('Skedari është bosh.');
            $head = array_map(fn($h) => mb_strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$h))), $head);
            if (!in_array('name', $head, true) || !in_array('price', $head, true)) throw new Exception('Kolonat e detyrueshme: name, price (opsionale: sku, cost, stock, min_stock, category).');
            $catMap = []; foreach ($pdo->query("SELECT category_id,name FROM categories") as $c) $catMap[mb_strtolower($c['name'])] = (int)$c['category_id'];
            $added = 0; $skipped = 0;
            $pdo->beginTransaction();
            while (($row = fgetcsv($fh, 0, $delim)) !== false) {
                if (count($row) < count($head)) $row = array_pad($row, count($head), '');
                $r = array_combine($head, array_slice($row, 0, count($head)));
                $name = trim($r['name'] ?? ''); if ($name === '') { $skipped++; continue; }
                $cn = trim($r['category'] ?? '') ?: 'Të tjera'; $ck = mb_strtolower($cn);
                if (!isset($catMap[$ck])) { $pdo->prepare("INSERT INTO categories(name) VALUES(?)")->execute([$cn]); $catMap[$ck] = (int)$pdo->lastInsertId(); }
                $sku = trim($r['sku'] ?? '');
                if ($sku !== '') { $d = $pdo->prepare("SELECT 1 FROM products WHERE store_id=? AND sku=?"); $d->execute([$store, $sku]); if ($d->fetchColumn()) { $skipped++; continue; } }
                $pdo->prepare("INSERT INTO products(name,sku,price,cost_price,stock_quantity,min_stock,category_id,store_id) VALUES(?,?,?,?,0,?,?,?)")
                    ->execute([$name, $sku ?: null, max(0, (float)str_replace(',', '.', $r['price'] ?? 0)), max(0, (float)str_replace(',', '.', $r['cost'] ?? 0)), max(0, (int)($r['min_stock'] ?? 5)), $catMap[$ck], $store]);
                $pid = (int)$pdo->lastInsertId(); $stk = max(0, (int)($r['stock'] ?? 0));
                if ($stk > 0) adjust_stock($pid, $stk, 'INITIAL', 'Importuar nga CSV', (int)$u['user_id'], $store);
                $added++;
            }
            $pdo->commit(); fclose($fh);
            log_activity('PRODUCT_IMPORT', "Importim CSV: $added të shtuar, $skipped të kapërcyer");
            flash("Importimi përfundoi: $added produkte të shtuara, $skipped të kapërcyera.");
        }
    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); flash($ex->getMessage(), 'danger'); }
    redirect('products.php' . (!empty($_POST['back']) ? '?' . ltrim((string)$_POST['back'], '?') : ''));
}

/* ---------- Lista ---------- */
$qs = trim($_GET['q'] ?? ''); $cat = (int)($_GET['cat'] ?? 0); $status = $_GET['status'] ?? '';
$sorts = ['name' => 'p.name', 'price' => 'p.price', 'stock' => 'p.stock_quantity', 'margin' => '(p.price-p.cost_price)/NULLIF(p.price,0)', 'newest' => 'p.product_id'];
$sort = isset($sorts[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'name'; $dir = ($_GET['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
$where = ["p.store_id=?"]; $params = [$store];
if ($qs !== '') { $where[] = "(p.name LIKE ? OR p.sku LIKE ?)"; $params[] = "%$qs%"; $params[] = "%$qs%"; }
if ($cat) { $where[] = "p.category_id=?"; $params[] = $cat; }
if ($status === 'low') $where[] = "p.is_active=1 AND p.stock_quantity<=p.min_stock AND p.stock_quantity>0";
elseif ($status === 'out') $where[] = "p.is_active=1 AND p.stock_quantity=0";
elseif ($status === 'inactive') $where[] = "p.is_active=0";
elseif ($status === 'active') $where[] = "p.is_active=1";
$W = implode(' AND ', $where);
$cnt = $pdo->prepare("SELECT COUNT(*) FROM products p WHERE $W"); $cnt->execute($params);
$pg = paginate((int)$cnt->fetchColumn(), 15, (int)($_GET['page'] ?? 1));
$l = $pdo->prepare("SELECT p.*,c.name cat_name,c.color,s.name sup_name FROM products p JOIN categories c ON c.category_id=p.category_id LEFT JOIN suppliers s ON s.supplier_id=p.supplier_id
   WHERE $W ORDER BY {$sorts[$sort]} $dir, p.name LIMIT {$pg['per']} OFFSET {$pg['offset']}");
$l->execute($params); $rows = $l->fetchAll();

$sq = $pdo->prepare("SELECT COUNT(*) total, COALESCE(SUM(is_active),0) active, COALESCE(SUM(stock_quantity*cost_price),0) val, COALESCE(SUM(is_active=1 AND stock_quantity<=min_stock AND stock_quantity>0),0) low, COALESCE(SUM(is_active=1 AND stock_quantity=0),0) outc FROM products WHERE store_id=?");
$sq->execute([$store]); $stat = $sq->fetch();
$cats = $pdo->query("SELECT category_id,name FROM categories ORDER BY name")->fetchAll();
$sups = $pdo->query("SELECT supplier_id,name FROM suppliers ORDER BY name")->fetchAll();
$back = http_build_query($_GET);
$sortLink = function ($key, $label) use ($sort, $dir) {
    $q = $_GET; $q['sort'] = $key; $q['dir'] = ($sort === $key && $dir === 'ASC') ? 'desc' : 'asc'; unset($q['page']);
    $ic = $sort === $key ? ($dir === 'ASC' ? ' <i class="bi bi-caret-up-fill"></i>' : ' <i class="bi bi-caret-down-fill"></i>') : '';
    return '<a href="?' . e(http_build_query($q)) . '">' . $label . $ic . '</a>';
};

$page_title = 'Produktet'; $active = 'products';
require __DIR__ . '/includes/header.php';
$actions = '<a class="btn btn-light" href="export.php?type=products"><i class="bi bi-filetype-csv me-1"></i>Eksporto</a>';
if ($canEdit) $actions .= '<button class="btn btn-light" data-bs-toggle="modal" data-bs-target="#importModal"><i class="bi bi-upload me-1"></i>Importo CSV</button><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#prodModal" data-reset data-title="Produkt i ri"><i class="bi bi-plus-lg me-1"></i>Produkt i ri</button>';
page_head('Produktet', 'Menaxho katalogun, çmimet dhe stokun', $actions);
?>
<div class="row g-3 mb-3">
  <div class="col-6 col-xl-3"><div class="kpi"><div class="kpi-label">Produkte gjithsej</div><div class="kpi-value"><?= (int)$stat['total'] ?></div><div class="kpi-foot"><?= (int)$stat['active'] ?> aktive</div></div></div>
  <?php if ($canEdit): ?><div class="col-6 col-xl-3"><div class="kpi"><div class="kpi-label">Vlera e stokut (kosto)</div><div class="kpi-value"><?= money($stat['val']) ?></div></div></div><?php endif; ?>
  <div class="col-6 col-xl-3"><a href="?status=low" class="text-reset"><div class="kpi"><div class="kpi-label">Stok i ulët</div><div class="kpi-value text-warning"><?= (int)$stat['low'] ?></div></div></a></div>
  <div class="col-6 col-xl-3"><a href="?status=out" class="text-reset"><div class="kpi"><div class="kpi-label">Pa stok</div><div class="kpi-value text-danger"><?= (int)$stat['outc'] ?></div></div></a></div>
</div>
<div class="panel flush">
  <form class="filter-bar" method="get">
    <div class="input-icon grow"><i class="bi bi-search"></i><input class="form-control" name="q" value="<?= e($qs) ?>" placeholder="Kërko sipas emrit ose barkodit…"></div>
    <select class="form-select" name="cat"><option value="0">Të gjitha kategoritë</option><?php foreach ($cats as $c): ?><option value="<?= $c['category_id'] ?>" <?= $cat == $c['category_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
    <select class="form-select" name="status"><option value="">Çdo status</option><?php foreach (['active' => 'Aktive', 'low' => 'Stok i ulët', 'out' => 'Pa stok', 'inactive' => 'Joaktive'] as $k => $v): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
    <button class="btn btn-primary"><i class="bi bi-funnel me-1"></i>Filtro</button><a class="btn btn-light" href="products.php">Pastro</a>
  </form>
  <div class="table-responsive"><table class="table table-hover"><thead><tr>
    <th class="sortable"><?= $sortLink('name', 'Produkti') ?></th><th>Kategoria</th><th class="sortable text-end"><?= $sortLink('price', 'Çmimi') ?></th>
    <?php if ($canEdit): ?><th class="text-end">Kosto</th><th class="sortable text-end"><?= $sortLink('margin', 'Marzhi') ?></th><?php endif; ?>
    <th class="sortable"><?= $sortLink('stock', 'Stoku') ?></th><?php if ($canEdit): ?><th class="text-end">Veprime</th><?php endif; ?></tr></thead><tbody>
  <?php foreach ($rows as $p):
      $margin = $p['price'] > 0 ? ($p['price'] - $p['cost_price']) / $p['price'] * 100 : 0;
      $sc = $p['stock_quantity'] == 0 ? 'danger' : ($p['stock_quantity'] <= $p['min_stock'] ? 'warning' : 'success');
      $pct = $p['min_stock'] > 0 ? min(100, $p['stock_quantity'] / ($p['min_stock'] * 3) * 100) : 100;
      $fill = ['product_id' => $p['product_id'], 'name' => $p['name'], 'sku' => $p['sku'], 'category_id' => $p['category_id'], 'supplier_id' => $p['supplier_id'], 'price' => $p['price'], 'cost_price' => $p['cost_price'], 'stock_quantity' => $p['stock_quantity'], 'min_stock' => $p['min_stock'], 'is_active' => $p['is_active']]; ?>
    <tr class="<?= $p['is_active'] ? '' : 'opacity-50' ?>">
      <td><div class="prod-cell"><span class="tile" style="background:<?= e($p['color']) ?>"><?= e(mb_strtoupper(mb_substr($p['name'], 0, 1))) ?></span><div><div class="fw-bold"><?= e($p['name']) ?> <?= $p['is_active'] ? '' : '<span class="badge-soft secondary">Joaktiv</span>' ?></div><small class="text-muted"><?= $p['sku'] ? e($p['sku']) : 'pa barkod' ?><?= $p['sup_name'] ? ' · ' . e($p['sup_name']) : '' ?></small></div></div></td>
      <td><span class="badge-soft" style="background:<?= e($p['color']) ?>22;color:<?= e($p['color']) ?>"><span class="color-dot" style="background:<?= e($p['color']) ?>;width:8px;height:8px"></span><?= e($p['cat_name']) ?></span></td>
      <td class="text-end fw-bold"><?= money($p['price']) ?></td>
      <?php if ($canEdit): ?><td class="text-end text-muted"><?= money($p['cost_price']) ?></td><td class="text-end"><span class="badge-soft <?= $margin >= 30 ? 'success' : ($margin >= 15 ? 'warning' : 'danger') ?>"><?= number_format($margin, 0) ?>%</span></td><?php endif; ?>
      <td style="min-width:140px"><div class="d-flex justify-content-between small"><b><?= (int)$p['stock_quantity'] ?></b><span class="text-muted">min <?= (int)$p['min_stock'] ?></span></div><div class="progress mt-1"><div class="progress-bar bg-<?= $sc ?>" style="width:<?= max(4, $pct) ?>%"></div></div></td>
      <?php if ($canEdit): ?><td class="text-end text-nowrap">
        <button class="btn btn-soft btn-icon" title="Rregullo stokun" data-bs-toggle="modal" data-bs-target="#stockModal" data-fill="<?= e(json_encode(['product_id' => $p['product_id'], 'quantity' => ''])) ?>" data-title="Stoku: <?= e($p['name']) ?>"><i class="bi bi-boxes"></i></button>
        <button class="btn btn-light btn-icon" title="Ndrysho" data-bs-toggle="modal" data-bs-target="#prodModal" data-fill="<?= e(json_encode($fill)) ?>" data-title="Ndrysho produktin"><i class="bi bi-pencil"></i></button>
        <form method="post" class="d-inline" data-confirm="Ky produkt do të fshihet përgjithmonë (nëse nuk ka shitje).<?= '' ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="product_id" value="<?= (int)$p['product_id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>"><button class="btn btn-light btn-icon text-danger" title="Fshi"><i class="bi bi-trash3"></i></button></form>
      </td><?php endif; ?></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="8"><div class="empty"><i class="bi bi-box-seam"></i>Asnjë produkt nuk u gjet.</div></td></tr><?php endif; ?>
  </tbody></table></div>
  <?= pagination_html($pg) ?>
</div>

<?php if ($canEdit): ?>
<div class="modal fade" id="prodModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered"><form class="modal-content" method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="product_id" value=""><input type="hidden" name="back" value="<?= e($back) ?>">
  <div class="modal-header"><h5 class="modal-title">Produkt i ri</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><div class="row g-3">
    <div class="col-md-8"><label class="form-label">Emri *</label><input class="form-control" name="name" required maxlength="150"></div>
    <div class="col-md-4"><label class="form-label">Barkodi / SKU</label><input class="form-control" name="sku" maxlength="40" placeholder="opsionale"></div>
    <div class="col-md-6"><label class="form-label">Kategoria *</label><select class="form-select" name="category_id" required><option value="">Zgjidh…</option><?php foreach ($cats as $c): ?><option value="<?= $c['category_id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label">Furnitori</label><select class="form-select" name="supplier_id"><option value="">—</option><?php foreach ($sups as $s): ?><option value="<?= $s['supplier_id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label">Çmimi i shitjes *</label><input type="number" step="0.01" min="0" class="form-control" name="price" required></div>
    <div class="col-md-3"><label class="form-label">Çmimi i blerjes</label><input type="number" step="0.01" min="0" class="form-control" name="cost_price" value="0"></div>
    <div class="col-md-3"><label class="form-label">Stoku <i class="bi bi-info-circle" title="Gjatë ndryshimit përdor butonin e stokut"></i></label><input type="number" min="0" class="form-control" name="stock_quantity" value="0"></div>
    <div class="col-md-3"><label class="form-label">Stoku minimal</label><input type="number" min="0" class="form-control" name="min_stock" value="5"></div>
    <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" id="pActive" checked><label class="form-check-label" for="pActive">Produkt aktiv (shfaqet në POS)</label></div></div>
  </div></div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Anulo</button><button class="btn btn-primary px-4">Ruaj</button></div>
</form></div></div>

<div class="modal fade" id="stockModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="adjust"><input type="hidden" name="product_id" value=""><input type="hidden" name="back" value="<?= e($back) ?>">
  <div class="modal-header"><h5 class="modal-title">Rregullo stokun</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <label class="form-label">Lloji i veprimit</label>
    <select class="form-select mb-3" name="mode"><option value="RESTOCK">➕ Furnizim (shto stok)</option><option value="REMOVE">➖ Zbrit (dëmtim, humbje)</option><option value="SET">🔢 Vendos sasinë e saktë (inventarizim)</option></select>
    <label class="form-label">Sasia</label><input type="number" min="0" class="form-control mb-3" name="quantity" required>
    <label class="form-label">Shënim</label><input class="form-control" name="note" maxlength="255" placeholder="p.sh. Fatura e furnitorit #123">
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Anulo</button><button class="btn btn-primary px-4">Apliko</button></div>
</form></div></div>

<div class="modal fade" id="importModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post" enctype="multipart/form-data">
  <?= csrf_field() ?><input type="hidden" name="action" value="import">
  <div class="modal-header"><h5 class="modal-title">Importo produkte nga CSV</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <p class="text-muted small">Rreshti i parë duhet të ketë kolonat: <code>name; price</code> dhe opsionalisht <code>sku; cost; stock; min_stock; category</code>. Ndarës: <code>;</code> ose <code>,</code>. Kategoritë që mungojnë krijohen automatikisht, SKU-të ekzistuese kapërcehen.</p>
    <input type="file" name="csv" accept=".csv,text/csv" class="form-control" required>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Anulo</button><button class="btn btn-primary px-4">Importo</button></div>
</form></div></div>
<script>
document.getElementById('prodModal').addEventListener('show.bs.modal', e => {
  const f = e.currentTarget.querySelector('form'), edit = !!(e.relatedTarget && e.relatedTarget.dataset.fill);
  f.elements['stock_quantity'].readOnly = edit;
});
</script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
