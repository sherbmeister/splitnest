<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_admin();
$msg=null;

function dump_database_sql($pdo, $dbName) {
  $sql = "-- Dump of {$dbName}\nSET FOREIGN_KEY_CHECKS=0;\n";
  $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
  foreach ($tables as $t) {
    $row = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM);
    $create = $row[1];
    $sql .= "\n-- Table structure for `$t`\nDROP TABLE IF EXISTS `$t`;\n" . $create . ";\n\n";
    $rows = $pdo->query("SELECT * FROM `$t`")->fetchAll(PDO::FETCH_ASSOC);
    if ($rows) {
      $sql .= "-- Dumping data for `$t`\n";
      foreach ($rows as $r) {
        $cols = array_map(fn($c)=>"`$c`", array_keys($r));
        $vals = array_map(function($v){ return isset($v) ? ("'" . str_replace("'","''", (string)$v) . "'") : "NULL"; }, array_values($r));
        $sql .= "INSERT INTO `$t` (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ");\n";
      }
      $sql .= "\n";
    }
  }
  $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
  return $sql;
}

if ($_SERVER['REQUEST_METHOD']==='POST') {
  check_csrf();
  if (isset($_POST['backup'])) {
    $sql = dump_database_sql($pdo, DB_NAME);
    header('Content-Type: application/sql');
    header('Content-Disposition: attachment; filename="bills-backup-'.date('Ymd-His').'.sql"');
    echo $sql;
    exit;
  } elseif (isset($_POST['restore']) && isset($_FILES['sqlfile'])) {
    if ($_FILES['sqlfile']['error']===UPLOAD_ERR_OK) {
      $content = file_get_contents($_FILES['sqlfile']['tmp_name']);
      $stmts = array_filter(array_map('trim', explode(';', $content)));
      $pdo->beginTransaction();
      try {
        foreach ($stmts as $s) { if ($s!=='') $pdo->exec($s); }
        $pdo->commit();
        $msg='Restore completed.';
      } catch (Exception $e) {
        $pdo->rollBack();
        $msg='Restore failed: ' . $e->getMessage();
      }
    } else { $msg='Upload failed.'; }
  }
}

include __DIR__ . '/header.php';
?>
<h1 class="text-2xl font-semibold mb-4">Admin Tools</h1>
<?php if($msg): ?><div class="mb-3 text-emerald-300"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

<div class="grid md:grid-cols-2 gap-6">
  <div class="bg-slate-800/60 p-4 rounded-2xl">
    <h2 class="font-semibold mb-2">Database backup</h2>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <button name="backup" class="px-4 py-2 rounded bg-indigo-600 hover:bg-indigo-500">Download .sql</button>
    </form>
  </div>
  <div class="bg-slate-800/60 p-4 rounded-2xl">
    <h2 class="font-semibold mb-2">Database restore</h2>
    <form method="post" enctype="multipart/form-data" onsubmit="return confirm('Restore will overwrite current data. Continue?');">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="file" name="sqlfile" accept=".sql" class="mb-3">
      <button name="restore" class="px-4 py-2 rounded bg-rose-600 hover:bg-rose-500">Upload & Restore</button>
    </form>
  </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
