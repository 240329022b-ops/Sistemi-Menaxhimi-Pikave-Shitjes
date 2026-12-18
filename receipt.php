<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare("SELECT s.*,u.name seller,c.name customer,c.loyalty_points,st.name store_name,st.address store_addr,st.phone store_phone
    FROM sales s JOIN users u ON u.user_id=s.user_id JOIN stores st ON st.store_id=s.store_id LEFT JOIN customers c ON c.customer_id=s.customer_id
    WHERE s.sale_id=? AND s.store_id=?");
$st->execute([$id, store_id()]);
$s = $st->fetch();
if (!$s || (current_user()['role'] === 'SELLER' && (int)$s['user_id'] !== (int)current_user()['user_id'])) { http_response_code(404); exit('Fatura nuk u gjet.'); }
$it = db()->prepare("SELECT * FROM sale_items WHERE sale_id=? ORDER BY sale_item_id");
$it->execute([$id]); $items = $it->fetchAll();
$embed = isset($_GET['embed']); $autoPrint = isset($_GET['print']);
?>
<!doctype html>
<html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Fatura <?= e($s['receipt_no']) ?></title>
<style>
*{box-sizing:border-box}body{margin:0;background:<?= $embed ? '#fff' : '#e5e7eb' ?>;font-family:'Courier New',ui-monospace,monospace;color:#111;font-size:13px}
.r{width:302px;margin:<?= $embed ? '0 auto' : '20px auto' ?>;background:#fff;padding:18px 16px;<?= $embed ? '' : 'box-shadow:0 10px 30px rgba(0,0,0,.15)' ?>}
.c{text-align:center}h1{font-size:17px;margin:0 0 2px}.m{color:#555;font-size:11px}hr{border:0;border-top:1px dashed #999;margin:10px 0}
table{width:100%;border-collapse:collapse}td{padding:2px 0;vertical-align:top}td.n{text-align:right;white-space:nowrap}
.row{display:flex;justify-content:space-between;padding:1px 0}.t{font-size:16px;font-weight:bold}
.stamp{margin:8px auto 0;border:2px solid #c00;color:#c00;font-weight:bold;padding:3px 8px;display:inline-block;transform:rotate(-6deg)}
.bar{display:flex;gap:2px;justify-content:center;height:34px;margin-top:8px}.bar i{display:block;background:#111;height:100%}
.tools{text-align:center;margin:14px}.tools button,.tools a{font:600 13px system-ui;padding:9px 16px;border-radius:9px;border:0;background:#4f46e5;color:#fff;cursor:pointer;text-decoration:none;margin:0 3px}
@media print{body{background:#fff}.tools{display:none}.r{margin:0;box-shadow:none;width:100%}}
</style></head><body>
<?php if (!$embed): ?><div class="tools"><button onclick="window.print()">🖨 Printo</button><a href="sale_view.php?id=<?= (int)$s['sale_id'] ?>">← Kthehu</a></div><?php endif; ?>
<div class="r">
  <div class="c"><h1><?= e($s['store_name']) ?></h1><div class="m"><?= e($s['store_addr']) ?><br><?= e($s['store_phone']) ?></div></div>
  <hr>
  <div class="row"><span>Fatura:</span><b><?= e($s['receipt_no']) ?></b></div>
  <div class="row"><span>Data:</span><span><?= fmt_dt($s['sale_date']) ?></span></div>
  <div class="row"><span>Shitësi:</span><span><?= e($s['seller']) ?></span></div>
  <?php if ($s['customer']): ?><div class="row"><span>Klienti:</span><span><?= e($s['customer']) ?></span></div><?php endif; ?>
  <hr>
  <table><?php foreach ($items as $i): ?>
    <tr><td colspan="2"><?= e($i['product_name']) ?></td></tr>
    <tr><td class="m"><?= (int)$i['quantity'] ?> × <?= number_format((float)$i['unit_price'], 2) ?></td><td class="n"><?= number_format((float)$i['subtotal'], 2) ?></td></tr>
  <?php endforeach; ?></table>
  <hr>
  <div class="row"><span>Nëntotali</span><span><?= money($s['subtotal']) ?></span></div>
  <?php if ($s['discount_amount'] > 0): ?><div class="row"><span>Zbritje<?= $s['points_used'] ? ' (' . (int)$s['points_used'] . ' pikë)' : '' ?></span><span>− <?= money($s['discount_amount']) ?></span></div><?php endif; ?>
  <?php if ($s['tax_amount'] > 0): ?><div class="row"><span>TVSH</span><span><?= money($s['tax_amount']) ?></span></div><?php endif; ?>
  <div class="row t"><span>TOTALI</span><span><?= money($s['total_amount']) ?></span></div>
  <hr>
  <div class="row"><span>Pagesa</span><span><?= e(pay_label($s['payment_method'])) ?></span></div>
  <?php if ($s['payment_method'] === 'CASH'): ?>
  <div class="row"><span>Marrë</span><span><?= money($s['amount_paid']) ?></span></div>
  <div class="row"><span>Kusuri</span><span><?= money($s['change_due']) ?></span></div><?php endif; ?>
  <?php if ($s['customer'] && $s['points_earned']): ?><div class="row"><span>Pikë të fituara</span><span>+<?= (int)$s['points_earned'] ?></span></div><?php endif; ?>
  <?php if ($s['note']): ?><hr><div class="m">Shënim: <?= e($s['note']) ?></div><?php endif; ?>
  <hr>
  <div class="c"><?php if ($s['status'] === 'REFUNDED'): ?><div class="stamp">RIMBURSUAR</div><?php endif; ?>
    <div class="m" style="margin-top:6px"><?= e(setting('receipt_footer', 'Faleminderit!')) ?></div>
    <div class="bar"><?php mt_srand((int)$s['sale_id']); for ($k = 0; $k < 38; $k++) echo '<i style="width:' . mt_rand(1, 3) . 'px"></i>'; ?></div>
    <div class="m"><?= e($s['receipt_no']) ?></div></div>
</div>
<?php if ($autoPrint): ?><script>window.onload=()=>window.print()</script><?php endif; ?>
</body></html>
