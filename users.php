<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lib/logs_lib.php';
require_once __DIR__ . '/lib/notifications_lib.php';
require_admin();

$msg = null;
$err = null;
if ($_SERVER['REQUEST_METHOD']==='POST') {
  check_csrf();
  try {
    if (isset($_POST['create'])) {
      $name=trim($_POST['name']??''); $email=strtolower(trim($_POST['email']??'')); $pass=$_POST['password']??'';
      $role=($_POST['role']??'user') === 'admin' ? 'admin' : 'user';
      if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass)<10) throw new RuntimeException('Enter a valid name, email and password of at least 10 characters.');
      $verified = isset($_POST['email_verified']) ? 'NOW()' : 'NULL';
      $pdo->prepare("INSERT INTO users (name,email,password_hash,role,email_verified_at,notify_app,notify_email,updated_at) VALUES (?,?,?,?,{$verified},?,?,NOW())")
        ->execute([$name,$email,password_hash($pass,PASSWORD_BCRYPT),$role,isset($_POST['notify_app'])?1:0,isset($_POST['notify_email'])?1:0]);
      $uid=(int)$pdo->lastInsertId();
      log_event($pdo, current_user(), 'user.create','user',$uid, json_encode(['name'=>$name,'email'=>$email,'role'=>$role]));
      $msg='User created.';
    } elseif (isset($_POST['update'])) {
      $uid=(int)$_POST['user_id'];
      $name=trim($_POST['name']??''); $email=strtolower(trim($_POST['email']??'')); $role=($_POST['role']??'user') === 'admin' ? 'admin' : 'user';
      if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid name and email.');
      $verifiedSql = isset($_POST['email_verified']) ? 'email_verified_at=COALESCE(email_verified_at,NOW()), email_verify_token_hash=NULL, email_verify_expires_at=NULL' : 'email_verified_at=NULL';
      $notifyApp = isset($_POST['notify_app']) ? 1 : 0;
      $notifyEmail = isset($_POST['notify_email']) ? 1 : 0;
      $pdo->prepare("UPDATE users SET name=?, email=?, role=?, notify_app=?, notify_email=?, {$verifiedSql}, updated_at=NOW() WHERE id=?")
        ->execute([$name,$email,$role,$notifyApp,$notifyEmail,$uid]);
      if (!empty($_POST['password'])) {
        if (strlen($_POST['password']) < 10) throw new RuntimeException('New password must be at least 10 characters.');
        $pdo->prepare("UPDATE users SET password_hash=?, failed_login_count=0, updated_at=NOW() WHERE id=?")->execute([password_hash($_POST['password'],PASSWORD_BCRYPT),$uid]);
      }
      if (isset($_POST['reset_2fa'])) {
        $pdo->prepare("UPDATE users SET two_factor_secret=NULL, two_factor_enabled_at=NULL, updated_at=NOW() WHERE id=?")->execute([$uid]);
      }
      log_event($pdo, current_user(), 'user.update','user',$uid, json_encode(['name'=>$name,'email'=>$email,'role'=>$role]));
      $msg='User updated.';
    } elseif (isset($_POST['delete'])) {
      $uid=(int)$_POST['user_id'];
      if ($uid === (int)current_user()['id']) throw new RuntimeException('You cannot delete your own account from here.');
      $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$uid]);
      log_event($pdo, current_user(), 'user.delete','user',$uid, null);
      $msg='User deleted.';
    } elseif (isset($_POST['remove_membership'])) {
      $uid=(int)$_POST['user_id'];
      $pdo->prepare("UPDATE household_members SET is_active=0 WHERE user_id=? AND is_active=1")->execute([$uid]);
      log_event($pdo, current_user(), 'admin.membership_remove','user',$uid, null);
      $msg='User removed from their current SplitNest.';
    } elseif (isset($_POST['send_verification'])) {
      $uid=(int)$_POST['user_id'];
      $stmt=$pdo->prepare("SELECT * FROM users WHERE id=?"); $stmt->execute([$uid]); $user=$stmt->fetch();
      if (!$user) throw new RuntimeException('User not found.');
      $token = bin2hex(random_bytes(32));
      $pdo->prepare("UPDATE users SET email_verify_token_hash=?, email_verify_expires_at=DATE_ADD(NOW(), INTERVAL 2 DAY), updated_at=NOW() WHERE id=?")
        ->execute([hash('sha256', $token),$uid]);
      send_splitnest_verification_email($pdo, $user, $token);
      $msg='Confirmation email sent. Ask the user to check spam as well.';
    } elseif (isset($_POST['backup'])) {
      $sql = "-- Dump of ".DB_NAME."\nSET FOREIGN_KEY_CHECKS=0;\n";
      $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
      foreach ($tables as $t) {
        $row = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM);
        $sql .= "\nDROP TABLE IF EXISTS `$t`;\n" . $row[1] . ";\n\n";
        $rows = $pdo->query("SELECT * FROM `$t`")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
          $cols = array_map(fn($c)=>"`$c`", array_keys($r));
          $vals = array_map(function($v){ return isset($v) ? ("'" . str_replace("'","''", (string)$v) . "'") : "NULL"; }, array_values($r));
          $sql .= "INSERT INTO `$t` (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ");\n";
        }
      }
      $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
      log_event($pdo, current_user(), 'admin.backup', null, null, null);
      header('Content-Type: application/sql');
      header('Content-Disposition: attachment; filename="splitnest-backup-'.date('Ymd-His').'.sql"');
      echo $sql;
      exit;
    } elseif (isset($_POST['restore']) && isset($_FILES['sqlfile'])) {
      if ($_FILES['sqlfile']['error']!==UPLOAD_ERR_OK) throw new RuntimeException('Upload failed.');
      $content = file_get_contents($_FILES['sqlfile']['tmp_name']);
      foreach (array_filter(array_map('trim', explode(';', $content))) as $s) if ($s!=='') $pdo->exec($s);
      log_event($pdo, current_user(), 'admin.restore', null, null, null);
      $msg='Restore completed.';
    }
  } catch (Exception $e) {
    $err = $e->getMessage();
  }
}

$status = [
  'users' => (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(),
  'verified' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE email_verified_at IS NOT NULL")->fetchColumn(),
  'unverified' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE email_verified_at IS NULL")->fetchColumn(),
  'households' => (int)$pdo->query("SELECT COUNT(*) FROM households")->fetchColumn(),
  'open' => (int)$pdo->query("SELECT COUNT(*) FROM households h WHERE EXISTS (SELECT 1 FROM household_members hm WHERE hm.household_id=h.id AND hm.is_active=1)")->fetchColumn(),
];
$users=$pdo->query("SELECT u.*, h.id household_id, h.name household_name, hm.member_role
  FROM users u
  LEFT JOIN household_members hm ON hm.user_id=u.id AND hm.is_active=1
  LEFT JOIN households h ON h.id=hm.household_id
  ORDER BY u.created_at DESC, u.name")->fetchAll();
$households=$pdo->query("SELECT h.*, owner.name owner_name,
    COUNT(DISTINCT CASE WHEN hm.is_active=1 THEN hm.user_id END) active_members,
    COUNT(DISTINCT p.id) periods_count,
    COALESCE(SUM(CASE WHEN p.is_closed=0 THEN e.amount ELSE 0 END),0) open_total
  FROM households h
  LEFT JOIN users owner ON owner.id=h.created_by_user_id
  LEFT JOIN household_members hm ON hm.household_id=h.id
  LEFT JOIN periods p ON p.household_id=h.id
  LEFT JOIN expenses e ON e.household_id=h.id AND e.period_id=p.id
  GROUP BY h.id
  ORDER BY h.created_at DESC")->fetchAll();
include __DIR__ . '/header.php';
?>
<h1 class="text-2xl font-semibold mb-4">Admin</h1>
<?php if($msg): ?><div class="mb-3 rounded bg-emerald-950/60 border border-emerald-800 p-3 text-emerald-200"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if($err): ?><div class="mb-3 rounded bg-rose-950/60 border border-rose-800 p-3 text-rose-200"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<section class="grid sm:grid-cols-5 gap-3 mb-6">
  <?php foreach($status as $label=>$value): ?>
    <div class="bg-slate-800/60 border border-slate-700 rounded-xl p-4">
      <div class="text-xs uppercase tracking-wide text-slate-400"><?= htmlspecialchars(str_replace('_',' ',$label)) ?></div>
      <div class="text-2xl font-semibold"><?= (int)$value ?></div>
    </div>
  <?php endforeach; ?>
</section>

<section class="bg-slate-800/40 p-4 rounded-2xl border border-slate-700 mb-8">
  <h2 class="font-semibold mb-3">Create registered user</h2>
  <form method="post" class="grid md:grid-cols-7 gap-3 items-end">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <input name="name" placeholder="Name" class="bg-slate-900 border border-slate-700 rounded p-2">
    <input name="email" type="email" placeholder="Email" class="bg-slate-900 border border-slate-700 rounded p-2">
    <input name="password" type="password" placeholder="Password" class="bg-slate-900 border border-slate-700 rounded p-2">
    <select name="role" class="bg-slate-900 border border-slate-700 rounded p-2"><option value="user">user</option><option value="admin">admin</option></select>
    <label class="text-sm flex items-center gap-2"><input type="checkbox" name="email_verified" checked> Verified</label>
    <label class="text-sm flex items-center gap-2"><input type="checkbox" name="notify_app" checked> App</label>
    <button name="create" class="px-3 py-2 rounded bg-indigo-600">Create</button>
  </form>
</section>

<section class="mb-8">
  <h2 class="font-semibold mb-3">Registered users</h2>
  <div class="grid gap-3">
    <?php foreach($users as $u): ?>
      <form method="post" class="grid lg:grid-cols-12 gap-2 items-center bg-slate-800/50 border border-slate-700 rounded-xl p-3">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
        <input name="name" value="<?= htmlspecialchars($u['name']) ?>" class="lg:col-span-2 bg-slate-900 border border-slate-700 rounded p-2">
        <input name="email" type="email" value="<?= htmlspecialchars($u['email']) ?>" class="lg:col-span-2 bg-slate-900 border border-slate-700 rounded p-2">
        <select name="role" class="bg-slate-900 border border-slate-700 rounded p-2"><option value="user" <?= $u['role']==='user'?'selected':'' ?>>user</option><option value="admin" <?= $u['role']==='admin'?'selected':'' ?>>admin</option></select>
        <input name="password" type="password" placeholder="New password" class="lg:col-span-2 bg-slate-900 border border-slate-700 rounded p-2">
        <div class="text-xs text-slate-300 lg:col-span-2">
          <div><?= $u['household_name'] ? htmlspecialchars($u['household_name']) : 'No active SplitNest' ?></div>
          <div><?= $u['email_verified_at'] ? 'Email verified' : 'Email not confirmed' ?> · <?= $u['two_factor_enabled_at'] ? '2FA on' : '2FA off' ?></div>
        </div>
        <div class="grid grid-cols-2 gap-1 text-xs">
          <label><input type="checkbox" name="email_verified" <?= $u['email_verified_at']?'checked':'' ?>> Verified</label>
          <label><input type="checkbox" name="notify_app" <?= $u['notify_app']?'checked':'' ?>> App</label>
          <label><input type="checkbox" name="notify_email" <?= $u['notify_email']?'checked':'' ?>> Email</label>
          <label><input type="checkbox" name="reset_2fa"> Reset 2FA</label>
        </div>
        <div class="flex flex-wrap gap-2">
          <button name="update" class="px-2 py-1 rounded bg-slate-700 hover:bg-slate-600">Save</button>
          <?php if(!$u['email_verified_at']): ?><button name="send_verification" class="px-2 py-1 rounded bg-indigo-700 hover:bg-indigo-600">Confirm email</button><?php endif; ?>
          <?php if($u['household_id']): ?><button name="remove_membership" class="px-2 py-1 rounded bg-amber-700 hover:bg-amber-600" onclick="return confirm('Remove this user from their active SplitNest?');">Remove home</button><?php endif; ?>
          <button name="delete" class="px-2 py-1 rounded bg-rose-700 hover:bg-rose-600" onclick="return confirm('Delete user?');">Delete</button>
        </div>
      </form>
    <?php endforeach; ?>
  </div>
</section>

<section class="bg-slate-800/40 p-4 rounded-2xl border border-slate-700 mb-8">
  <h2 class="font-semibold mb-3">Global SplitNest status</h2>
  <div class="overflow-x-auto">
    <table class="min-w-full text-sm">
      <thead class="bg-slate-800 border-b border-slate-700"><tr><th class="p-2 text-left">SplitNest</th><th class="p-2 text-left">Owner</th><th class="p-2 text-right">Members</th><th class="p-2 text-right">Periods</th><th class="p-2 text-right">Open total</th><th class="p-2 text-left">Created</th></tr></thead>
      <tbody>
      <?php foreach($households as $h): ?>
        <tr class="border-b border-slate-800">
          <td class="p-2"><?= htmlspecialchars($h['name']) ?></td>
          <td class="p-2"><?= htmlspecialchars($h['owner_name'] ?? 'Unknown') ?></td>
          <td class="p-2 text-right"><?= (int)$h['active_members'] ?></td>
          <td class="p-2 text-right"><?= (int)$h['periods_count'] ?></td>
          <td class="p-2 text-right">£<?= number_format((float)$h['open_total'],2) ?></td>
          <td class="p-2"><?= htmlspecialchars($h['created_at']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="bg-slate-800/60 p-4 rounded-2xl">
  <h2 class="font-semibold mb-2">Admin tools</h2>
  <div class="grid md:grid-cols-2 gap-4">
    <form method="post"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><button name="backup" class="px-4 py-2 rounded bg-indigo-600 hover:bg-indigo-500">Download database (.sql)</button></form>
    <form method="post" enctype="multipart/form-data" onsubmit="return confirm('Restore will overwrite current data. Continue?');">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="file" name="sqlfile" accept=".sql" class="mb-3">
      <button name="restore" class="px-4 py-2 rounded bg-rose-600 hover:bg-rose-500">Upload & Restore</button>
    </form>
  </div>
</section>
<?php include __DIR__ . '/footer.php'; ?>
