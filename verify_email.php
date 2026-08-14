<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

$token = $_GET['token'] ?? '';
$message = 'Verification link is invalid or expired.';
$ok = false;
if (is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token)) {
  $hash = hash('sha256', $token);
  $stmt = $pdo->prepare("SELECT * FROM users WHERE email_verify_token_hash=? AND email_verify_expires_at > NOW()");
  $stmt->execute([$hash]);
  $user = $stmt->fetch();
  if ($user) {
    $pdo->prepare("UPDATE users SET email_verified_at=NOW(), email_verify_token_hash=NULL, email_verify_expires_at=NULL, updated_at=NOW() WHERE id=?")->execute([(int)$user['id']]);
    $ok = true;
    $message = 'Email confirmed. You can now sign in.';
  }
}

include __DIR__ . '/header.php';
?>
<div class="max-w-md mx-auto bg-slate-800/60 p-6 rounded-2xl border border-slate-700 text-center">
  <h1 class="text-2xl font-semibold mb-3"><?= $ok ? 'Email confirmed' : 'Email verification' ?></h1>
  <p class="<?= $ok ? 'text-emerald-200' : 'text-rose-200' ?>"><?= htmlspecialchars($message) ?></p>
  <a class="inline-flex mt-5 px-4 py-2 rounded bg-indigo-600 hover:bg-indigo-500" href="login.php">Go to login</a>
</div>
<?php include __DIR__ . '/footer.php'; ?>
