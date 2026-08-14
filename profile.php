<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib/security_lib.php';
require_once __DIR__ . '/lib/logs_lib.php';
require_once __DIR__ . '/lib/notifications_lib.php';
require_login();
$u = current_user(true);
$msg = null;
$err = null;

function avatar_url($user) {
  return !empty($user['avatar_path'])
    ? (UPLOAD_URL . '/' . basename($user['avatar_path']))
    : ('https://api.dicebear.com/9.x/initials/svg?seed=' . urlencode($user['name']));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  check_csrf();
  if (isset($_POST['save_identity'])) {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $current = $_POST['current_password'] ?? '';
    if (!password_verify($current, $u['password_hash'])) $err = 'Current password is incorrect.';
    elseif ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Enter a valid name and email address.';
    else {
      try {
        $emailChanged = strtolower($email) !== strtolower($u['email']);
        if ($emailChanged) {
          $token = bin2hex(random_bytes(32));
          $pdo->prepare('UPDATE users SET name=?, email=?, email_verified_at=NULL, email_verify_token_hash=?, email_verify_expires_at=DATE_ADD(NOW(), INTERVAL 2 DAY), updated_at=NOW() WHERE id=?')
            ->execute([$name, $email, hash('sha256', $token), $u['id']]);
          send_splitnest_verification_email($pdo, ['id'=>$u['id'], 'name'=>$name, 'email'=>$email], $token);
        } else {
          $pdo->prepare('UPDATE users SET name=?, email=?, updated_at=NOW() WHERE id=?')->execute([$name, $email, $u['id']]);
        }
        log_event($pdo, $u, 'profile.identity_update', 'user', $u['id'], json_encode(['email'=>$email]));
        $u = current_user(true);
        $msg = $emailChanged ? 'Account details updated. Confirm your new email address before your next sign-in. Make sure to check your spam folder for emails from SplitNest.' : 'Account details updated.';
      } catch (Exception $e) {
        $err = 'That email address may already be in use.';
      }
    }
  } elseif (isset($_POST['save_password'])) {
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['new_password_confirm'] ?? '';
    if (!password_verify($current, $u['password_hash'])) $err = 'Current password is incorrect.';
    elseif (strlen($new) < 10 || !preg_match('/[A-Z]/', $new) || !preg_match('/[a-z]/', $new) || !preg_match('/[0-9]/', $new)) $err = 'Use at least 10 characters with uppercase, lowercase and a number.';
    elseif ($new !== $confirm) $err = 'The new passwords do not match.';
    else {
      $pdo->prepare('UPDATE users SET password_hash=?, updated_at=NOW() WHERE id=?')->execute([password_hash($new, PASSWORD_BCRYPT), $u['id']]);
      log_event($pdo, $u, 'profile.password_update', 'user', $u['id']);
      $u = current_user(true);
      $msg = 'Password updated.';
    }
  } elseif (isset($_POST['save_notifications'])) {
    $notifyApp = isset($_POST['notify_app']) ? 1 : 0;
    $notifyEmail = isset($_POST['notify_email']) ? 1 : 0;
    $pdo->prepare('UPDATE users SET notify_app=?, notify_email=?, updated_at=NOW() WHERE id=?')->execute([$notifyApp, $notifyEmail, $u['id']]);
    log_event($pdo, $u, 'profile.notifications_update', 'user', $u['id'], json_encode(['app'=>$notifyApp,'email'=>$notifyEmail]));
    $u = current_user(true);
    $msg = 'Notification preferences saved.';
  } elseif (isset($_POST['upload_avatar'])) {
    if (($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
      $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
      if (!in_array($ext, ['jpg','jpeg','png','gif','webp'], true)) $err = 'Unsupported file type.';
      else {
        $fname = 'u' . $u['id'] . '_' . time() . '.' . $ext;
        $dest = UPLOAD_DIR . '/' . $fname;
        if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0775, true);
        if (move_uploaded_file($_FILES['avatar']['tmp_name'], $dest)) {
          $pdo->prepare('UPDATE users SET avatar_path=?, updated_at=NOW() WHERE id=?')->execute([$dest, $u['id']]);
          log_event($pdo, $u, 'profile.avatar_update', 'user', $u['id']);
          $u = current_user(true);
          $msg = 'Profile picture updated.';
        } else $err = 'Upload failed.';
      }
    } else $err = 'Choose an image to upload.';
  } elseif (isset($_POST['start_2fa'])) {
    $_SESSION['twofa_setup_secret'] = new_totp_secret();
    $msg = 'Scan the QR code, then enter a code to enable 2FA.';
  } elseif (isset($_POST['confirm_2fa'])) {
    $secret = $_SESSION['twofa_setup_secret'] ?? '';
    if (!$secret || !totp_verify($secret, $_POST['code'] ?? '')) $err = 'That authenticator code is invalid or expired.';
    else {
      $pdo->prepare('UPDATE users SET two_factor_secret=?, two_factor_enabled_at=NOW(), updated_at=NOW() WHERE id=?')->execute([$secret, $u['id']]);
      unset($_SESSION['twofa_setup_secret']);
      log_event($pdo, $u, 'profile.2fa_enable', 'user', $u['id']);
      $u = current_user(true);
      $msg = 'Two-factor authentication is enabled.';
    }
  } elseif (isset($_POST['disable_2fa'])) {
    $current = $_POST['current_password'] ?? '';
    if (!password_verify($current, $u['password_hash'])) $err = 'Current password is incorrect.';
    else {
      $pdo->prepare('UPDATE users SET two_factor_secret=NULL, two_factor_enabled_at=NULL, updated_at=NOW() WHERE id=?')->execute([$u['id']]);
      unset($_SESSION['twofa_setup_secret']);
      log_event($pdo, $u, 'profile.2fa_disable', 'user', $u['id']);
      $u = current_user(true);
      $msg = 'Two-factor authentication disabled.';
    }
  }
}

$secret = $_SESSION['twofa_setup_secret'] ?? null;
$otpauth = $secret ? 'otpauth://totp/SplitNest:' . rawurlencode($u['email']) . '?secret=' . $secret . '&issuer=SplitNest&algorithm=SHA1&digits=6&period=30' : '';
include __DIR__ . '/header.php';
?>
<h1 class="text-2xl font-semibold mb-4">Account settings</h1>
<?php if($msg): ?><div class="mb-3 text-emerald-300"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if($err): ?><div class="mb-3 text-rose-300"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<div class="grid md:grid-cols-2 gap-6">
  <section class="bg-slate-800/60 p-4 rounded-2xl border border-slate-700">
    <h2 class="font-semibold mb-3">Profile</h2>
    <div class="flex items-center gap-4 mb-4">
      <img src="<?= htmlspecialchars(avatar_url($u)) ?>" class="w-20 h-20 rounded-full border border-slate-700 object-cover" alt="">
      <form method="post" enctype="multipart/form-data" class="grid gap-2">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <input type="file" name="avatar" accept="image/*" class="text-sm file:mr-3 file:py-2 file:px-3 file:rounded file:border-0 file:bg-indigo-600 file:text-white">
        <button name="upload_avatar" class="px-3 py-2 rounded bg-slate-700 hover:bg-slate-600">Upload picture</button>
      </form>
    </div>
    <form method="post" class="grid gap-3">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <label>Name<input name="name" required value="<?= htmlspecialchars($u['name']) ?>" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2"></label>
      <label>Email<input name="email" type="email" required value="<?= htmlspecialchars($u['email']) ?>" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2"></label>
      <label>Current password<input name="current_password" type="password" required autocomplete="current-password" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2"></label>
      <button name="save_identity" class="px-4 py-2 rounded bg-indigo-600 hover:bg-indigo-500">Save profile</button>
    </form>
  </section>

  <section class="bg-slate-800/60 p-4 rounded-2xl border border-slate-700">
    <h2 class="font-semibold mb-3">Notifications</h2>
    <p class="text-sm text-slate-400 mb-3">Choose how you want to hear about new house expenses added by other members.</p>
    <form method="post" class="grid gap-3">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <label class="flex items-center gap-3"><input type="checkbox" name="notify_app" <?= !empty($u['notify_app']) ? 'checked' : '' ?>> <span>App and web notifications</span></label>
      <label class="flex items-center gap-3"><input type="checkbox" name="notify_email" <?= !empty($u['notify_email']) ? 'checked' : '' ?>> <span>Email notifications</span></label>
      <button name="save_notifications" class="px-4 py-2 rounded bg-indigo-600 hover:bg-indigo-500">Save notifications</button>
    </form>
  </section>

  <section class="bg-slate-800/60 p-4 rounded-2xl border border-slate-700">
    <h2 class="font-semibold mb-3">Password</h2>
    <form method="post" class="grid gap-3">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <label>Current password<input name="current_password" type="password" required autocomplete="current-password" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2"></label>
      <label>New password<input name="new_password" type="password" required autocomplete="new-password" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2"></label>
      <label>Confirm new password<input name="new_password_confirm" type="password" required autocomplete="new-password" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2"></label>
      <p class="text-xs text-slate-400">Use at least 10 characters with uppercase, lowercase and a number.</p>
      <button name="save_password" class="px-4 py-2 rounded bg-indigo-600 hover:bg-indigo-500">Change password</button>
    </form>
  </section>

  <section class="bg-slate-800/60 p-4 rounded-2xl border border-slate-700">
    <h2 class="font-semibold mb-3">Two-factor authentication</h2>
    <?php if (!empty($u['two_factor_enabled_at'])): ?>
      <div class="mb-4 text-emerald-300">2FA is enabled for this account.</div>
      <form method="post" class="grid gap-3">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <label>Current password<input name="current_password" type="password" required autocomplete="current-password" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2"></label>
        <button name="disable_2fa" class="px-4 py-2 rounded bg-rose-700 hover:bg-rose-600">Disable 2FA</button>
      </form>
    <?php elseif ($secret): ?>
      <p class="text-sm text-slate-400 mb-3">Scan this QR code with Google Authenticator, 1Password, Authy or another TOTP app.</p>
      <div class="flex flex-wrap gap-4 items-center mb-4">
        <img src="<?= htmlspecialchars(qr_url($otpauth)) ?>" class="w-56 h-56 rounded bg-white p-2" alt="SplitNest 2FA QR code">
        <div class="text-sm text-slate-300"><div>Setup key</div><code class="block mt-1 p-2 rounded bg-slate-900 break-all"><?= htmlspecialchars(chunk_split($secret, 4, ' ')) ?></code></div>
      </div>
      <form method="post" class="grid gap-3">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <label>6-digit code<input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2"></label>
        <button name="confirm_2fa" class="px-4 py-2 rounded bg-indigo-600 hover:bg-indigo-500">Enable 2FA</button>
      </form>
    <?php else: ?>
      <p class="text-sm text-slate-400 mb-3">Require a time-based authenticator code after entering your password.</p>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <button name="start_2fa" class="px-4 py-2 rounded bg-indigo-600 hover:bg-indigo-500">Set up 2FA</button>
      </form>
    <?php endif; ?>
  </section>
</div>
<?php include __DIR__ . '/footer.php'; ?>
