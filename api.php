<?php
/** API JSON për terminalin POS: pagesa (checkout) dhe shtim i shpejtë i klientit. */
require_once __DIR__ . '/includes/functions.php';
header('Content-Type: application/json; charset=utf-8');

if (!current_user()) json_out(['ok' => false, 'error' => 'Sesioni ka skaduar. Kyçu përsëri.'], 401);
if (time() - ($_SESSION['last_activity'] ?? time()) > SESSION_TIMEOUT) json_out(['ok' => false, 'error' => 'Sesioni ka skaduar. Kyçu përsëri.'], 401);
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'Metodë e palejuar.'], 405);
if (!csrf_ok()) json_out(['ok' => false, 'error' => 'Token CSRF i pavlefshëm. Rifresko faqen.'], 419);

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) json_out(['ok' => false, 'error' => 'Të dhëna të pavlefshme.'], 400);
$action = $in['action'] ?? '';
$user = current_user(); $store = store_id(); $pdo = db();

/* ---------------- Klient i ri ---------------- */
if ($action === 'customer_add') {
    $name = trim((string)($in['name'] ?? '')); $phone = trim((string)($in['phone'] ?? '')); $email = trim((string)($in['email'] ?? ''));
    if ($name === '' || mb_strlen($name) > 150) json_out(['ok' => false, 'error' => 'Emri i klientit është i detyrueshëm.']);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) json_out(['ok' => false, 'error' => 'Email-i nuk është valid.']);
    $pdo->prepare("INSERT INTO customers(name,phone,email,store_id) VALUES(?,?,?,?)")->execute([$name, $phone ?: null, $email ?: null, $store]);
    $id = (int)$pdo->lastInsertId();
    log_activity('CUSTOMER_CREATE', "Klienti «$name» u shtua nga POS");
    json_out(['ok' => true, 'customer' => ['id' => $id, 'name' => $name, 'phone' => $phone, 'points' => 0]]);
}

/* ---------------- Checkout ---------------- */
if ($action === 'checkout') {
    try {
        $cart = $in['cart'] ?? [];
        if (!is_array($cart) || !$cart) throw new Exception('Shporta është bosh.');
        $method = $in['payment_method'] ?? 'CASH';
        if (!in_array($method, ['CASH', 'CARD', 'OTHER'], true)) throw new Exception('Metoda e pagesës nuk është valide.');
        $discType = ($in['discount_type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
        $discVal = max(0.0, (float)($in['discount_value'] ?? 0));
        $usePoints = !empty($in['use_points']);
        $customerId = (int)($in['customer_id'] ?? 0);
        $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 255);
        $taxRate = max(0.0, (float)setting('tax_rate', 0));
        $redeemC = max(1, (int)round((float)setting('loyalty_redeem_value', 0.05) * 100));
        $loyaltyRate = max(0.0, (float)setting('loyalty_rate', 1));

        $pdo->beginTransaction();

        // Bashko rreshtat e njëjtë dhe lexo çmimet NGA DATABAZA (kurrë nga klienti)
        $qtys = [];
        foreach ($cart as $line) {
            $pid = (int)($line['id'] ?? 0); $qty = (int)($line['qty'] ?? 0);
            if ($pid < 1 || $qty < 1 || $qty > 9999) continue;
            $qtys[$pid] = ($qtys[$pid] ?? 0) + $qty;
        }
        if (!$qtys) throw new Exception('Shporta është bosh.');
        ksort($qtys);   // rend i qëndrueshëm → shmang deadlock

        $lines = []; $subC = 0;
        $sel = $pdo->prepare("SELECT product_id,name,price,cost_price,stock_quantity,is_active FROM products WHERE product_id=? AND store_id=? FOR UPDATE");
        foreach ($qtys as $pid => $qty) {
            $sel->execute([$pid, $store]); $p = $sel->fetch();
            if (!$p || !$p['is_active']) throw new Exception('Një produkt nuk është më i disponueshëm.');
            if ($p['stock_quantity'] < $qty) throw new Exception('Stok i pamjaftueshëm për: ' . $p['name'] . ' (në stok: ' . $p['stock_quantity'] . ')');
            $unitC = (int)round((float)$p['price'] * 100);
            $lineC = $unitC * $qty; $subC += $lineC;
            $lines[] = ['p' => $p, 'qty' => $qty, 'unitC' => $unitC, 'lineC' => $lineC];
        }

        // Zbritja manuale
        $discC = $discType === 'percent' ? (int)round($subC * min(100.0, $discVal) / 100) : min($subC, (int)round($discVal * 100));
        $maxSeller = (float)setting('max_seller_discount', 10);
        if ($user['role'] === 'SELLER' && $subC > 0 && ($discC / $subC * 100) > $maxSeller + 0.001)
            throw new Exception('Shitësit mund të japin zbritje maksimale ' . rtrim(rtrim(number_format($maxSeller, 2), '0'), '.') . '%. Kërko miratim nga menaxheri.');

        // Klienti & pikët
        $cust = null; $ptsUsed = 0; $ptsDiscC = 0;
        if ($customerId > 0) {
            $c = $pdo->prepare("SELECT customer_id,name,loyalty_points FROM customers WHERE customer_id=? AND store_id=? FOR UPDATE");
            $c->execute([$customerId, $store]); $cust = $c->fetch();
            if (!$cust) throw new Exception('Klienti nuk u gjet.');
            if ($usePoints) {
                $ptsUsed = min((int)$cust['loyalty_points'], intdiv(max(0, $subC - $discC), $redeemC));
                $ptsDiscC = $ptsUsed * $redeemC;
            }
        }
        $taxableC = $subC - $discC - $ptsDiscC;
        $taxC = (int)round($taxableC * $taxRate / 100);
        $totalC = $taxableC + $taxC;

        // Pagesa
        $paidC = $totalC;
        if ($method === 'CASH') {
            $paidC = (int)round((float)($in['amount_paid'] ?? 0) * 100);
            if ($paidC < $totalC) throw new Exception('Shuma e paguar është më e vogël se totali.');
        }
        $changeC = $paidC - $totalC;
        $earned = $cust ? (int)floor(($totalC / 100) * $loyaltyRate) : 0;

        $pdo->prepare("INSERT INTO sales(subtotal,discount_amount,tax_amount,total_amount,payment_method,amount_paid,change_due,customer_id,points_earned,points_used,note,user_id,store_id)
                       VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)")
            ->execute([$subC / 100, ($discC + $ptsDiscC) / 100, $taxC / 100, $totalC / 100, $method, $paidC / 100, $changeC / 100,
                       $cust ? (int)$cust['customer_id'] : null, $earned, $ptsUsed, $note ?: null, $user['user_id'], $store]);
        $saleId = (int)$pdo->lastInsertId();
        $receipt = 'POS-' . str_pad((string)$saleId, 6, '0', STR_PAD_LEFT);
        $pdo->prepare("UPDATE sales SET receipt_no=? WHERE sale_id=?")->execute([$receipt, $saleId]);

        $ins = $pdo->prepare("INSERT INTO sale_items(sale_id,product_id,product_name,quantity,unit_price,cost_price,subtotal) VALUES(?,?,?,?,?,?,?)");
        foreach ($lines as $l) {
            $ins->execute([$saleId, $l['p']['product_id'], $l['p']['name'], $l['qty'], $l['unitC'] / 100, $l['p']['cost_price'], $l['lineC'] / 100]);
            adjust_stock((int)$l['p']['product_id'], -$l['qty'], 'SALE', "Shitja $receipt", (int)$user['user_id'], $store);
        }
        if ($cust) {
            $pdo->prepare("UPDATE customers SET loyalty_points=loyalty_points-?+?, total_spent=total_spent+? WHERE customer_id=?")
                ->execute([$ptsUsed, $earned, $totalC / 100, $cust['customer_id']]);
        }
        $pdo->commit();
        log_activity('SALE', "Shitja $receipt · " . number_format($totalC / 100, 2) . ' · ' . $method);
        json_out(['ok' => true, 'sale_id' => $saleId, 'receipt_no' => $receipt, 'total' => $totalC / 100, 'change' => $changeC / 100,
                  'points_earned' => $earned, 'receipt_url' => 'receipt.php?id=' . $saleId]);
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_out(['ok' => false, 'error' => $ex->getMessage()]);
    }
}
json_out(['ok' => false, 'error' => 'Veprim i panjohur.'], 400);
