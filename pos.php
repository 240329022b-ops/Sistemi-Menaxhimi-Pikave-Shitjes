<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$store = store_id();

$q = db()->prepare("SELECT p.product_id id,p.name,p.sku,p.price,p.stock_quantity stock,p.min_stock,p.category_id cat,c.color FROM products p JOIN categories c ON c.category_id=p.category_id WHERE p.store_id=? AND p.is_active=1 ORDER BY p.name");
$q->execute([$store]);
$products = array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'sku' => $r['sku'], 'price' => (float)$r['price'], 'stock' => (int)$r['stock'], 'min' => (int)$r['min_stock'], 'cat' => (int)$r['cat'], 'color' => $r['color']], $q->fetchAll());
$cats = db()->query("SELECT category_id id,name,color FROM categories ORDER BY name")->fetchAll();
$q = db()->prepare("SELECT customer_id id,name,phone,loyalty_points points FROM customers WHERE store_id=? ORDER BY name");
$q->execute([$store]);
$customers = array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'phone' => $r['phone'], 'points' => (int)$r['points']], $q->fetchAll());

$page_title = 'Terminali POS'; $active = 'pos'; $body_class = 'pos-mode';
require __DIR__ . '/includes/header.php';
?>
<div class="pos-layout">
  <!-- Produktet -->
  <section class="pos-left">
    <div class="pos-search">
      <div class="input-icon flex-grow-1"><i class="bi bi-search"></i><input id="posSearch" class="form-control form-control-lg" placeholder="Kërko produkt ose skano barkodin… (F2)" autocomplete="off"></div>
      <button class="btn btn-light" id="heldBtn" title="Shitjet në pritje"><i class="bi bi-pause-circle me-1"></i><span class="d-none d-md-inline">Në pritje</span> <span class="badge-soft brand" id="heldCount">0</span></button>
    </div>
    <div class="pos-cats" id="posCats"></div>
    <div class="pos-grid" id="posGrid"></div>
  </section>

  <!-- Shporta -->
  <aside class="cart">
    <div class="cart-head"><h5><i class="bi bi-cart3 me-2"></i>Shporta <span class="badge-soft brand" id="cartCount">0</span></h5>
      <div class="d-flex gap-1"><button class="btn btn-light btn-icon" id="holdBtn" title="Vendos në pritje (F4)"><i class="bi bi-pause-fill"></i></button><button class="btn btn-light btn-icon text-danger" id="clearBtn" title="Zbraz shportën"><i class="bi bi-trash3"></i></button></div></div>
    <div class="cart-items" id="cartItems"></div>
    <div class="cart-foot">
      <div class="cart-opts">
        <select class="form-select form-select-sm" id="custSel"><option value="">👤 Pa klient</option>
          <?php foreach ($customers as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?><?= $c['phone'] ? ' · ' . e($c['phone']) : '' ?></option><?php endforeach; ?></select>
        <div class="input-group input-group-sm"><input type="number" min="0" step="0.01" class="form-control" id="discVal" placeholder="Zbritje" value=""><select class="form-select" id="discType" style="max-width:68px;flex:none"><option value="percent">%</option><option value="fixed"><?= e(setting('currency', '€')) ?></option></select></div>
      </div>
      <div class="d-flex justify-content-between align-items-center mb-2" id="custRow">
        <button class="btn btn-soft btn-sm" id="newCustBtn" type="button"><i class="bi bi-person-plus"></i> Klient i ri</button>
        <label class="form-check form-switch small mb-0" id="ptsWrap" hidden><input class="form-check-input" type="checkbox" id="usePts"> <span id="ptsLabel">Përdor pikët</span></label>
      </div>
      <div class="tot-row"><span>Nëntotali</span><span id="tSub">0.00</span></div>
      <div class="tot-row" id="rowDisc" hidden><span>Zbritje</span><span id="tDisc"></span></div>
      <div class="tot-row" id="rowPts" hidden><span>Pikë besnikërie</span><span id="tPts"></span></div>
      <div class="tot-row" id="rowTax" hidden><span>TVSH (<span id="taxPct"></span>%)</span><span id="tTax"></span></div>
      <div class="tot-row grand"><span>Totali</span><span id="tTotal">0.00</span></div>
      <button class="btn btn-primary pay-btn w-100 mt-3" id="payBtn" disabled><i class="bi bi-credit-card-2-front me-2"></i>Paguaj <kbd class="ms-2" style="background:rgba(255,255,255,.2);color:#fff;border-color:transparent">F9</kbd></button>
    </div>
  </aside>
</div>

<!-- Modal pagese -->
<div class="modal fade" id="payModal" tabindex="-1" data-bs-backdrop="static"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title"><i class="bi bi-wallet2 me-2"></i>Pagesa</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <div class="text-center text-muted small">Totali për pagesë</div>
    <div class="big-total mb-3" id="payTotal">0.00</div>
    <div class="pay-methods mb-3">
      <button type="button" class="pay-m active" data-m="CASH"><i class="bi bi-cash-coin"></i>Para në dorë</button>
      <button type="button" class="pay-m" data-m="CARD"><i class="bi bi-credit-card-2-front"></i>Kartelë</button>
      <button type="button" class="pay-m" data-m="OTHER"><i class="bi bi-wallet2"></i>Tjetër</button>
    </div>
    <div id="cashBox">
      <label class="form-label">Shuma e marrë</label>
      <input type="number" step="0.01" min="0" class="form-control form-control-lg mb-2" id="paid">
      <div class="quick-cash mb-3" id="quickCash"></div>
      <div class="change-box ok" id="changeBox"><span>Kusuri</span><b id="changeVal">0.00</b></div>
    </div>
    <div class="mt-3"><label class="form-label">Shënim (opsional)</label><input class="form-control" id="saleNote" maxlength="255" placeholder="p.sh. porosi e posaçme"></div>
  </div>
  <div class="modal-footer"><button class="btn btn-light" data-bs-dismiss="modal">Anulo</button><button class="btn btn-primary px-4" id="confirmPay"><i class="bi bi-check2-circle me-1"></i>Përfundo shitjen</button></div>
</div></div></div>

<!-- Modal sukses + faturë -->
<div class="modal fade" id="doneModal" tabindex="-1" data-bs-backdrop="static"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-body text-center">
    <div class="confirm-ico" style="background:#dcfce7;color:#16a34a"><i class="bi bi-check-lg"></i></div>
    <h4 class="fw-bold mt-2 mb-0">Shitja u regjistrua!</h4>
    <p class="text-muted mb-1" id="doneInfo"></p>
    <iframe class="receipt-frame my-3" id="receiptFrame" title="Fatura"></iframe>
    <div class="d-flex gap-2"><button class="btn btn-light flex-fill" id="printBtn"><i class="bi bi-printer me-1"></i>Printo</button><button class="btn btn-primary flex-fill" id="newSaleBtn"><i class="bi bi-plus-circle me-1"></i>Shitje e re</button></div>
  </div>
</div></div></div>

<!-- Shitjet në pritje -->
<div class="modal fade" id="heldModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title"><i class="bi bi-pause-circle me-2"></i>Shitjet në pritje</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body" id="heldList"></div>
</div></div></div>

<!-- Klient i ri -->
<div class="modal fade" id="custModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-sm"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Klient i ri</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><label class="form-label">Emri *</label><input class="form-control mb-2" id="ncName"><label class="form-label">Telefoni</label><input class="form-control mb-2" id="ncPhone"><label class="form-label">Email</label><input type="email" class="form-control" id="ncEmail"></div>
  <div class="modal-footer"><button class="btn btn-primary w-100" id="ncSave">Ruaj klientin</button></div>
</div></div></div>

<script>
window.POS = <?= json_js([
    'products' => $products, 'cats' => $cats, 'customers' => $customers,
    'taxRate' => (float)setting('tax_rate', 0), 'redeem' => (float)setting('loyalty_redeem_value', 0.05),
    'currency' => setting('currency', '€'), 'role' => current_user()['role'], 'maxSellerDisc' => (float)setting('max_seller_discount', 10),
    'storeKey' => 'pos_held_' . $store,
]) ?>;
</script>
<?php $page_scripts = ['assets/pos.js']; require __DIR__ . '/includes/footer.php'; ?>
