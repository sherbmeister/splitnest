<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib/notifications_lib.php';
require_once __DIR__ . '/lib/households_lib.php';

if (!defined('ALLOW_REGISTRATION') || !ALLOW_REGISTRATION) { http_response_code(404); exit('Registration is closed.'); }
if (current_user()) { header('Location: index.php'); exit; }

function splitnest_password_errors(string $password): array {
  $errors = [];
  if (strlen($password) < 10) $errors[] = 'at least 10 characters';
  if (!preg_match('/[A-Z]/', $password)) $errors[] = 'one uppercase letter';
  if (!preg_match('/[a-z]/', $password)) $errors[] = 'one lowercase letter';
  if (!preg_match('/[0-9]/', $password)) $errors[] = 'one number';
  if (!preg_match('/[^A-Za-z0-9]/', $password)) $errors[] = 'one symbol';
  return $errors;
}

function splitnest_new_challenge(): void {
  $a = random_int(3, 12);
  $b = random_int(2, 9);
  $_SESSION['register_challenge'] = ['q' => "$a + $b", 'a' => (string)($a + $b)];
}

if (empty($_SESSION['register_challenge'])) splitnest_new_challenge();
$error = null;
$sent = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  check_csrf();
  $name = trim($_POST['name'] ?? '');
  $email = strtolower(trim($_POST['email'] ?? ''));
  $householdName = trim($_POST['household_name'] ?? '');
  $password = $_POST['password'] ?? '';
  $confirm = $_POST['password_confirm'] ?? '';
  $answer = trim($_POST['human_code'] ?? '');
  $passwordErrors = splitnest_password_errors($password);

  if ($answer === '' || !hash_equals((string)($_SESSION['register_challenge']['a'] ?? ''), $answer)) {
    $error = 'Human verification code was not correct.';
  } elseif ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $error = 'Enter your name and a valid email address.';
  } elseif ($householdName === '') {
    $error = 'Enter a name for your first SplitNest household.';
  } elseif ($password !== $confirm) {
    $error = 'Passwords do not match.';
  } elseif ($passwordErrors) {
    $error = 'Use a stronger password with ' . implode(', ', $passwordErrors) . '.';
  } else {
    try {
      $token = bin2hex(random_bytes(32));
      $hash = hash('sha256', $token);
      $pdo->beginTransaction();
      $pdo->prepare("INSERT INTO users (name,email,password_hash,role,email_verify_token_hash,email_verify_expires_at,updated_at)
        VALUES (?,?,?,'user',?,DATE_ADD(NOW(), INTERVAL 2 DAY),NOW())")
        ->execute([$name, $email, password_hash($password, PASSWORD_BCRYPT), $hash]);
      $userId = (int)$pdo->lastInsertId();
      create_household_for_user($pdo, $userId, $householdName);
      $pdo->commit();
      send_splitnest_verification_email($pdo, ['id'=>$userId, 'name'=>$name, 'email'=>$email], $token);
      unset($_SESSION['register_challenge']);
      $sent = true;
    } catch (Exception $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      $error = strpos($e->getMessage(), 'Duplicate') !== false ? 'That email address is already registered.' : 'Registration failed. Please try again.';
      splitnest_new_challenge();
    }
  }
}

include __DIR__ . '/header.php';
?>
<div class="max-w-xl mx-auto bg-slate-800/60 p-6 rounded-2xl border border-slate-700 shadow">
  <h1 class="text-2xl font-semibold mb-2">Create your SplitNest</h1>
  <p class="text-sm text-slate-400 mb-5">Register with your email, confirm it, then invite registered house members into your SplitNest.</p>
  <?php if($error): ?><div class="mb-4 rounded bg-rose-950/60 border border-rose-800 p-3 text-rose-200"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <?php if($sent): ?>
    <div class="rounded bg-emerald-950/60 border border-emerald-800 p-4 text-emerald-100">
      Account created. Check your email to confirm your SplitNest account. Make sure to check your spam folder for emails from SplitNest.
    </div>
    <div class="mt-5"><a class="text-indigo-300 underline" href="login.php">Back to login</a></div>
  <?php else: ?>
    <form method="post" class="grid gap-4">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <label>Name
        <input name="name" required value="<?= htmlspecialchars($_POST['name'] ?? '') ?>" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
      </label>
      <label>Email
        <input name="email" type="email" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
      </label>
      <label>Your SplitNest name
        <input name="household_name" required value="<?= htmlspecialchars($_POST['household_name'] ?? '') ?>" placeholder="Flat 2, Family house, Uni house..." class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
      </label>
      <div class="grid md:grid-cols-2 gap-4">
        <label>Password
          <input name="password" type="password" required autocomplete="new-password" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
        </label>
        <label>Confirm password
          <input name="password_confirm" type="password" required autocomplete="new-password" class="mt-1 w-full bg-slate-900 border border-slate-700 rounded p-2">
        </label>
      </div>
      <p class="text-xs text-slate-400">Use at least 10 characters with uppercase, lowercase, a number and a symbol.</p>
      <label>Human check: <?= htmlspecialchars($_SESSION['register_challenge']['q'] ?? '') ?>
        <input name="human_code" inputmode="numeric" required class="mt-1 w-32 bg-slate-900 border border-slate-700 rounded p-2">
      </label>
      <button class="px-4 py-2 rounded bg-indigo-600 hover:bg-indigo-500">Create account</button>
    </form>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>
