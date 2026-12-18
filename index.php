<?php
require_once __DIR__ . '/includes/functions.php';
if (current_user()) redirect('dashboard.php');

$error = '';
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = mb_strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    // Mbrojtje nga sulmet brute-force: maks. 5 tentativa të dështuara në 15 minuta
    $c = db()->prepare("SELECT COUNT(*) FROM login_attempts WHERE email=? AND ip=? AND attempted_at > (NOW() - INTERVAL 15 MINUTE)");
    $c->execute([$email, $ip]);
    if ((int)$c->fetchColumn() >= 5) {
        $error = 'Shumë tentativa të dështuara. Provo përsëri pas 15 minutash.';
    } else {
        $stmt = db()->prepare("SELECT user_id,name,email,password_hash,role,store_id FROM users WHERE email=? AND is_active=1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            unset($user['password_hash']);
            $_SESSION['user'] = $user;
            $_SESSION['last_activity'] = time();
            db()->prepare("DELETE FROM login_attempts WHERE email=? AND ip=?")->execute([$email, $ip]);
            db()->prepare("UPDATE users SET last_login=NOW() WHERE user_id=?")->execute([$user['user_id']]);
            log_activity('LOGIN', 'Hyrje në sistem');
            redirect('dashboard.php');
        }
        db()->prepare("INSERT INTO login_attempts(email,ip) VALUES(?,?)")->execute([$email, $ip]);
        $error = 'Email ose fjalëkalimi nuk është i saktë.';
    }
}
$biz = setting('business_name', 'POS Pro');
?>
<!doctype html>
<html lang="sq" data-bs-theme="light">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kyçja · <?= e($biz) ?></title>
<script>try{var t=localStorage.getItem('pos_theme');if(t)document.documentElement.setAttribute('data-bs-theme',t);}catch(e){}</script>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/style.css?v=2" rel="stylesheet">
</head>
<body>
<div class="login-wrap">
  <section class="login-hero">
    <div class="d-flex align-items-center gap-3">
      <span class="brand-mark" style="background:rgba(255,255,255,.2);box-shadow:none"><i class="bi bi-lightning-charge-fill"></i></span>
      <span class="fs-4" style="letter-spacing:-.5px"><b>POS</b>Pro</span>
    </div>
    <div>
      <h1>Menaxho pikën tënde të shitjes me inteligjencë.</h1>
      <p>Shitje të shpejta, stok në kohë reale, klientë të fidelizuar dhe raporte që të tregojnë fitimin e vërtetë.</p>
      <div class="feat"><i class="bi bi-upc-scan"></i><div><b>Terminal i shpejtë POS</b><span>Barkod, zbritje, pikë besnikërie dhe faturë me një klikim.</span></div></div>
      <div class="feat"><i class="bi bi-graph-up-arrow"></i><div><b>Analitikë e plotë</b><span>Fitimi, marzhi, produktet më të shitura dhe orët me trafik.</span></div></div>
      <div class="feat"><i class="bi bi-shield-lock"></i><div><b>Siguri e nivelit të lartë</b><span>Role, auditim i veprimeve dhe mbrojtje nga sulmet.</span></div></div>
    </div>
    <small style="opacity:.7">© <?= date('Y') ?> <?= e($biz) ?></small>
  </section>

  <section class="login-form-side">
    <div class="login-card">
      <div class="d-flex justify-content-end mb-3"><button class="icon-btn" id="themeToggle" type="button"><i class="bi bi-moon-stars-fill"></i></button></div>
      <h2>Mirë se u ktheve 👋</h2>
      <p class="text-muted mb-4">Kyçu për të vazhduar te paneli i menaxhimit.</p>
      <?php if ($error): ?><div class="alert alert-danger d-flex gap-2 align-items-center"><i class="bi bi-exclamation-octagon-fill"></i><?= e($error) ?></div><?php endif; ?>
      <?php if (!empty($_SESSION['flash'])): foreach ($_SESSION['flash'] as $f): ?><div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div><?php endforeach; unset($_SESSION['flash']); endif; ?>
      <form method="post" id="loginForm" autocomplete="on">
        <?= csrf_field() ?>
        <div class="mb-3"><label class="form-label">Email</label>
          <div class="input-icon"><i class="bi bi-envelope"></i><input class="form-control form-control-lg" type="email" name="email" id="email" required autofocus value="<?= e($_POST['email'] ?? '') ?>" placeholder="emri@pos.local"></div></div>
        <div class="mb-4"><label class="form-label">Fjalëkalimi</label>
          <div class="input-icon"><i class="bi bi-lock"></i><input class="form-control form-control-lg" type="password" name="password" id="password" required placeholder="••••••••" style="padding-right:46px">
            <button type="button" id="togglePw" class="btn btn-link position-absolute top-50 end-0 translate-middle-y text-muted" tabindex="-1"><i class="bi bi-eye"></i></button></div></div>
        <button class="btn btn-primary btn-lg w-100">Kyçu <i class="bi bi-arrow-right ms-1"></i></button>
      </form>
      <div class="demo-accounts">
        <div class="small text-muted fw-semibold">Llogari demo (kliko për t'u plotësuar):</div>
        <?php foreach ([['admin@pos.local', 'Administrator', 'Qasje e plotë', 'bi-shield-fill-check'], ['manager@pos.local', 'Menaxher', 'Produkte, raporte, inventar', 'bi-briefcase-fill'], ['seller@pos.local', 'Shitës', 'POS dhe shitje', 'bi-person-fill']] as $d): ?>
          <button type="button" class="demo-btn" data-email="<?= e($d[0]) ?>"><span class="avatar sm"><i class="bi <?= e($d[3]) ?>"></i></span><span><b><?= e($d[1]) ?></b><small><?= e($d[0]) ?> · <?= e($d[2]) ?></small></span></button>
        <?php endforeach; ?>
        <div class="small text-muted">Fjalëkalimi për të gjitha: <code>password</code></div>
      </div>
    </div>
  </section>
</div>
<script>
const root=document.documentElement,tb=document.getElementById('themeToggle');
function ic(){tb.innerHTML=root.getAttribute('data-bs-theme')==='dark'?'<i class="bi bi-sun-fill"></i>':'<i class="bi bi-moon-stars-fill"></i>'}ic();
tb.onclick=()=>{const n=root.getAttribute('data-bs-theme')==='dark'?'light':'dark';root.setAttribute('data-bs-theme',n);try{localStorage.setItem('pos_theme',n)}catch(e){}ic()};
document.getElementById('togglePw').onclick=function(){const p=document.getElementById('password');p.type=p.type==='password'?'text':'password';this.innerHTML='<i class="bi bi-eye'+(p.type==='password'?'':'-slash')+'"></i>'};
document.querySelectorAll('.demo-btn').forEach(b=>b.onclick=()=>{document.getElementById('email').value=b.dataset.email;document.getElementById('password').value='password'});
</script>
</body></html>
