<?php
require_once __DIR__ . '/logs_lib.php';
function get_active_period($pdo, $household_id) {
  $stmt = $pdo->prepare("SELECT * FROM periods WHERE household_id=? AND is_closed=0 ORDER BY start_date DESC LIMIT 1");
  $stmt->execute([$household_id]);
  $p = $stmt->fetch();
  if (!$p) {
    $first = (new DateTime('first day of this month'))->format('Y-m-d');
    $name = (new DateTime($first))->format('M Y');
    $pdo->prepare("INSERT INTO periods (household_id,name,start_date,is_closed) VALUES (?,?,?,0)")->execute([$household_id,$name,$first]);
    $id = $pdo->lastInsertId();
    $stmt = $pdo->prepare("SELECT * FROM periods WHERE id=?");
    $stmt->execute([$id]);
    $p = $stmt->fetch();
  }
  return $p;
}
function list_closed_periods($pdo, $household_id) {
  $stmt = $pdo->prepare("SELECT * FROM periods WHERE household_id=? AND is_closed=1 ORDER BY start_date DESC");
  $stmt->execute([$household_id]);
  return $stmt->fetchAll();
}
function period_by_id($pdo, $id) {
  $stmt = $pdo->prepare("SELECT * FROM periods WHERE id=?");
  $stmt->execute([$id]);
  return $stmt->fetch();
}
function close_active_and_open_next($pdo, $household_id, $user=null) {
  require_once __DIR__ . '/recurring_lib.php';
  $pdo->beginTransaction();
  try {
    $active = get_active_period($pdo, $household_id);
    if (!$active) throw new Exception('No active period');
    $start = new DateTime($active['start_date']);
    $end = (clone $start)->modify('last day of this month')->format('Y-m-d');
    $pdo->prepare("UPDATE periods SET is_closed=1, end_date=? WHERE id=?")->execute([$end, $active['id']]);
    $next_start = (new DateTime($active['start_date']))->modify('first day of next month')->format('Y-m-d');
    $next_name = (new DateTime($next_start))->format('M Y');
    $pdo->prepare("INSERT INTO periods (household_id,name,start_date,is_closed) VALUES (?,?,?,0)")->execute([$household_id,$next_name,$next_start]);
    $next_id = $pdo->lastInsertId();
    apply_recurring_rules($pdo, $household_id, $next_id);
    $pdo->commit();
    log_event($pdo, $user, 'period.close', 'period', $active['id'], json_encode(['closed'=>$active['name'], 'opened'=>$next_name]));
    return $next_id;
  } catch (Exception $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
function undo_last_close($pdo, $household_id, $user=null) {
  $pdo->beginTransaction();
  try {
    $stmt = $pdo->prepare("SELECT * FROM periods WHERE household_id=? AND is_closed=0 ORDER BY start_date DESC LIMIT 1");
    $stmt->execute([$household_id]);
    $active = $stmt->fetch();
    if (!$active) throw new Exception('No active period to revert.');
    $stmt = $pdo->prepare("SELECT * FROM periods WHERE household_id=? AND is_closed=1 ORDER BY start_date DESC LIMIT 1");
    $stmt->execute([$household_id]);
    $last_closed = $stmt->fetch();
    if (!$last_closed) throw new Exception('No previously closed month found to restore.');

    $manual_count = (int)$pdo->query("SELECT COUNT(*) FROM expenses e LEFT JOIN recurring_applied ra ON ra.expense_id=e.id AND ra.period_id=".(int)$active['id']." WHERE e.period_id=".(int)$active['id']." AND ra.id IS NULL")->fetchColumn();
    $settle_count = (int)$pdo->query("SELECT COUNT(*) FROM settlements WHERE period_id=".(int)$active['id'])->fetchColumn();
    if ($manual_count>0 || $settle_count>0) {
      throw new Exception('Cannot restore: current month already has manual expenses or settlements. Delete them first, then retry.');
    }
    $exp_ids = $pdo->query("SELECT expense_id FROM recurring_applied WHERE period_id=".(int)$active['id'])->fetchAll(PDO::FETCH_COLUMN);
    if ($exp_ids) {
      $in = implode(',', array_map('intval', $exp_ids));
      $pdo->exec("DELETE FROM expense_shares WHERE expense_id IN ($in)");
      $pdo->exec("DELETE FROM expenses WHERE id IN ($in)");
      $pdo->prepare("DELETE FROM recurring_applied WHERE period_id=?")->execute([$active['id']]);
    }
    $pdo->prepare("DELETE FROM periods WHERE id=?")->execute([$active['id']]);
    $pdo->prepare("UPDATE periods SET is_closed=0, end_date=NULL WHERE id=?")->execute([$last_closed['id']]);

    $pdo->commit();
    log_event($pdo, $user, 'period.undo_close', 'period', $last_closed['id'], json_encode(['restored'=>$last_closed['name']]));
    return $last_closed['id'];
  } catch (Exception $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
?>
