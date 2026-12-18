<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$u = current_user(); $store = store_id(); $id = (int)($_GET['id'] ?? 0);

$st = db()->prepare("SELECT s.*,u.name seller,c.name customer,c.phone cphone,ru.name refunder FROM sales s JOIN users u ON u.user_id=s.user_id
   LEFT JOIN customers c ON c.customer_id=s.customer_id LEFT JOIN users ru ON ru.user_id=s.refunded_by WHERE s.sale_id=? AND s.store_id=?");
$st->execute([$id, $store]); $s = $st->fetch();
if (!$s || ($u['role'] === 'SELLER' && (int)$s['user_id'] !== (int)$u['user_id'])) { flash('Shitja nuk u gjet.', 'danger'); redirect('sales.php'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'refund') {
    verify_csrf();
    if (!is_manager()) { flash('Vetëm menaxheri ose administratori mund të bëjë rimbursim.', 'danger'); redirect("sale_view.php?id=$id"); }
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $lock = $pdo->prepare("SELECT status,customer_id,points_earned,points_used,total_amount,receipt_no FROM sales WHERE sale_id=? AND store_id=? FOR UPDATE");
        $lock->execute([$id, $store]); $cur = $lock->fetch();
        if (!$cur || $cur['status'] !== 'COMPLETED') throw new Exception('Kjo shitje nuk mund të rimbursohet.');
        $items = $pdo->prepare("SELECT product_id,quantity FROM sale_items WHERE sale_id=?"); $items->execute([$id]);
        foreach ($items->fetchAll() as $it) adjust_stock((int)$it['product_id'], (int)$it['quantity'], 'REFUND', 'Rimbursim i ' . $cur['receipt_no'], (int)$u['user_id'], $store);
        if ($cur['customer_id']) {
            $pdo->prepare("UPDATE customers SET loyalty_points=GREATEST(0, loyalty_points-?+?), total_spent=GREATEST(0,total_spent-?) WHERE customer_id=?")
                ->execute([$cur['points_earned'], $cur['points_used'], $cur['total_amount'], $cur['customer_id']]);
        }
        $pdo->prepare("UPDATE sales SET status='REFUNDED', refunded_at=NOW(), refunded_by=? WHERE sale_id=?")->execute([$u['user_id'], $id]);
        $pdo->commit();
        log_activity('SALE_REFUND', 'Rimbursim i ' . $cur['receipt_no'] . ' · ' . number_format((float)$cur['total_amount'], 2));
        flash('Shitja u rimbursua dhe stoku u kthye.');
    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); flash($ex->getMessage(), 'danger'); }
    redirect("sale_view.php?id=$id");
}
$it = db()->prepare("SELECT * FROM sale_items WHERE sale_id=? ORDER BY sale_item_id"); $it->execute([$id]); $items = $it->fetchAll();
$cost = array_sum(array_map(fn($i) => $i['quantity'] * $i['cost_price'], $items));
$profit = (float)$s['total_amount'] - (float)$s['tax_amount'] - $cost;

$page_title = 'Shitja ' . $s['receipt_no']; $active = 'sales';
require __DIR__ . '/includes/header.php';
$actions = '<a class="btn btn-light" href="sales.php"><i class="bi bi-arrow-left me-1"></i>Kthehu</a><a class="btn btn-light" target="_blank" href="receipt.php?id=' . $id . '&print=1"><i class="bi bi-printer me-1"></i>Printo faturën</a>';
if (is_manager() && $s['status'] === 'COMPLETED') $actions .= '<form method="post" class="d-inline" data-confirm="Stoku do të kthehet dhe shitja do të shënohet si e rimbursuar. Ky veprim nuk kthehet mbrapsht.">' . csrf_field() . '<input type="hidden" name="action" value="refund"><button class="btn btn-danger"><i class="bi bi-arrow-counterclockwise me-1"></i>Rimburso</button></form>';
page_head('Fatura ' . $s['receipt_no'], fmt_dt($s['sale_date']) . ' · ' . $s['seller'], $actions);
?>
<div class="row g-4">
  <div class="col-lg-8"><div class="panel flush">
    <div class="p-3 px-4 panel-title mb-0"><h5>Artikujt</h5><?= $s['status'] === 'REFUNDED' ? '<span class="badge-soft danger"><i class="bi bi-arrow-counterclockwise"></i> Rimbursuar</span>' : '<span class="badge-soft success"><i class="bi bi-check-circle"></i> Kryer</span>' ?></div>
    <div class="table-responsive"><table class="table"><thead><tr><th>Produkti</th><th class="text-end">Çmimi</th><th class="text-center">Sasia</th><th class="text-end">Totali</th></tr></thead><tbody>
    <?php foreach ($items as $i): ?><tr><td class="fw-semibold"><?= e($i['product_name']) ?></td><td class="text-end"><?= money($i['unit_price']) ?></td><td class="text-center"><?= (int)$i['quantity'] ?></td><td class="text-end fw-bold"><?= money($i['subtotal']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
  </div></div>
  <div class="col-lg-4"><div class="panel mb-3">
    <div class="stat-row"><span>Nëntotali</span><b><?= money($s['subtotal']) ?></b></div>
    <?php if ($s['discount_amount'] > 0): ?><div class="stat-row"><span>Zbritje<?= $s['points_used'] ? ' (' . (int)$s['points_used'] . ' pikë)' : '' ?></span><b>− <?= money($s['discount_amount']) ?></b></div><?php endif; ?>
    <?php if ($s['tax_amount'] > 0): ?><div class="stat-row"><span>TVSH</span><b><?= money($s['tax_amount']) ?></b></div><?php endif; ?>
    <div class="stat-row"><span class="fw-bold text-body">Totali</span><b class="fs-5"><?= money($s['total_amount']) ?></b></div>
    <div class="stat-row"><span>Pagesa</span><b><i class="bi <?= pay_icon($s['payment_method']) ?> me-1"></i><?= e(pay_label($s['payment_method'])) ?></b></div>
    <?php if ($s['payment_method'] === 'CASH'): ?><div class="stat-row"><span>Marrë / Kusur</span><b><?= money($s['amount_paid']) ?> / <?= money($s['change_due']) ?></b></div><?php endif; ?>
    <?php if (is_manager()): ?><div class="stat-row"><span>Fitimi i kësaj shitjeje</span><b class="text-success"><?= money($profit) ?></b></div><?php endif; ?>
  </div>
  <div class="panel">
    <div class="stat-row"><span>Shitësi</span><b><?= e($s['seller']) ?></b></div>
    <div class="stat-row"><span>Klienti</span><b><?= $s['customer'] ? '<a href="customers.php?id=' . (int)$s['customer_id'] . '">' . e($s['customer']) . '</a>' : '—' ?></b></div>
    <?php if ($s['customer']): ?><div class="stat-row"><span>Pikë</span><b>+<?= (int)$s['points_earned'] ?><?= $s['points_used'] ? ' / −' . (int)$s['points_used'] : '' ?></b></div><?php endif; ?>
    <?php if ($s['note']): ?><div class="stat-row"><span>Shënim</span><b><?= e($s['note']) ?></b></div><?php endif; ?>
    <?php if ($s['status'] === 'REFUNDED'): ?><div class="stat-row"><span>Rimbursuar nga</span><b><?= e($s['refunder'] ?: '—') ?> · <?= fmt_dt($s['refunded_at']) ?></b></div><?php endif; ?>
  </div></div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
