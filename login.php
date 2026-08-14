<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib/security_lib.php';
require_once __DIR__ . '/lib/notifications_lib.php';
if (current_user()) { header('Location: index.php'); exit; }
$error = null;
$notice = null;
function splitnest_login_challenge(): void {
  $a = random_int(2, 11);
  $b = random_int(2, 9);
  $_SESSION['login_challenge'] = ['q' => "$a + $b", 'a' => (string)($a + $b)];
}
if (empty($_SESSION['login_failures'])) $_SESSION['login_failures'] = 0;
if ((int)$_SESSION['login_failures'] >= 2 && empty($_SESSION['login_challenge'])) splitnest_login_challenge();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (isset($_POST['verify_2fa'])) {
    $uid = (int)($_SESSION['pending_2fa_user_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id=?');
    $stmt->execute([$uid]);
    $u = $stmt->fetch();
    if ($u && !empty($u['two_factor_secret']) && totp_verify($u['two_factor_secret'], $_POST['code'] ?? '')) {
      unset($_SESSION['pending_2fa_user_id']);
      session_regenerate_id(true);
      $_SESSION['login_failures'] = 0;
      unset($_SESSION['login_challenge']);
      $pdo->prepare("UPDATE users SET failed_login_count=0, last_login_at=NOW() WHERE id=?")->execute([(int)$u['id']]);
      $_SESSION['user'] = $u;
      header('Location: index.php'); exit;
    } else {
      $error = 'Invalid authenticator code';
    }
  } else {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $pass = $_POST['password'] ?? '';
    if ((int)($_SESSION['login_failures'] ?? 0) >= 2) {
      $answer = trim($_POST['human_code'] ?? '');
      if ($answer === '' || !hash_equals((string)($_SESSION['login_challenge']['a'] ?? ''), $answer)) {
        $error = 'Human verification code was not correct.';
        splitnest_login_challenge();
      }
    }
    if (!$error && isset($_POST['resend_verification'])) {
      $stmt = $pdo->prepare('SELECT * FROM users WHERE email=?');
      $stmt->execute([$email]);
      $u = $stmt->fetch();
      if ($u && empty($u['email_verified_at'])) {
        $token = bin2hex(random_bytes(32));
        $pdo->prepare("UPDATE users SET email_verify_token_hash=?, email_verify_expires_at=DATE_ADD(NOW(), INTERVAL 2 DAY), updated_at=NOW() WHERE id=?")
          ->execute([hash('sha256', $token), (int)$u['id']]);
        send_splitnest_verification_email($pdo, $u, $token);
      }
      $notice = 'If that email is registered and unconfirmed, a new confirmation link was sent. Make sure to check your spam folder for emails from SplitNest.';
    }
    if (!$error && !$notice) {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE email=?');
    $stmt->execute([$email]);
    $u = $stmt->fetch();
    if ($u && password_verify($pass, $u['password_hash'])) {
      if (empty($u['email_verified_at'])) {
        $error = 'Confirm your email before signing in. Make sure to check your spam folder for emails from SplitNest.';
      } else {
      if (!empty($u['two_factor_enabled_at']) && !empty($u['two_factor_secret'])) {
        $_SESSION['pending_2fa_user_id'] = (int)$u['id'];
      } else {
        session_regenerate_id(true);
        $_SESSION['login_failures'] = 0;
        unset($_SESSION['login_challenge']);
        $pdo->prepare("UPDATE users SET failed_login_count=0, last_login_at=NOW() WHERE id=?")->execute([(int)$u['id']]);
        $_SESSION['user'] = $u;
        header('Location: index.php'); exit;
      }
      }
    } else {
      $_SESSION['login_failures'] = (int)($_SESSION['login_failures'] ?? 0) + 1;
      if ($u) $pdo->prepare("UPDATE users SET failed_login_count=failed_login_count+1 WHERE id=?")->execute([(int)$u['id']]);
      if ((int)$_SESSION['login_failures'] >= 2) splitnest_login_challenge();
      $error = 'Invalid credentials';
    }
    }
  }
}
include __DIR__ . '/header.php';
?>
<div class="max-w-md mx-auto bg-slate-800/60 p-6 rounded-2xl shadow">
  <h1 class="text-2xl font-semibold mb-4"><?= !empty($_SESSION['pending_2fa_user_id']) ? 'Two-factor verification' : 'Login' ?></h1>
  <?php if($error): ?><div class="mb-3 text-red-300"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <?php if($notice): ?><div class="mb-3 text-emerald-300"><?= htmlspecialchars($notice) ?></div><?php endif; ?>
  <?php if (!empty($_SESSION['pending_2fa_user_id'])): ?>
  <form method="post">
    <input type="hidden" name="verify_2fa" value="1">
    <label class="block mb-4">Authenticator code
      <input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2" placeholder="000000">
    </label>
    <button class="px-4 py-2 rounded bg-indigo-600 hover:bg-indigo-500">Verify code</button>
  </form>
  <?php else: ?>
  <form method="post">
    <label class="block mb-2">Email
      <input name="email" type="email" required class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
    </label>
    <label class="block mb-4">Password
      <input name="password" type="password" required class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
    </label>
    <?php if ((int)($_SESSION['login_failures'] ?? 0) >= 2): ?>
    <label class="block mb-4">Human check: <?= htmlspecialchars($_SESSION['login_challenge']['q'] ?? '') ?>
      <input name="human_code" inputmode="numeric" required class="mt-1 w-32 bg-slate-900 border border-slate-700 rounded p-2">
    </label>
    <?php endif; ?>
    <button class="px-4 py-2 rounded bg-indigo-600 hover:bg-indigo-500">Sign in</button>
    <button name="resend_verification" value="1" class="ml-2 px-4 py-2 rounded bg-slate-700 hover:bg-slate-600">Resend confirmation</button>
  </form>
  <p class="mt-4 text-sm text-slate-400">New here? <a class="text-indigo-300 underline" href="register.php">Create your SplitNest account</a>. If you registered already, check your spam folder for emails from SplitNest.</p>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>
