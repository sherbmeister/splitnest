<?php
require_once __DIR__ . '/periods_lib.php';
function household_members($pdo, $household_id) {
  $stmt = $pdo->prepare("SELECT u.* FROM household_members hm JOIN users u ON u.id=hm.user_id WHERE hm.household_id=? AND hm.is_active=1 ORDER BY u.name");
  $stmt->execute([$household_id]);
  return $stmt->fetchAll();
}
function expenses_for_period($pdo, $household_id, $period_id) {
  $stmt = $pdo->prepare("SELECT e.*, u.name AS payer_name FROM expenses e LEFT JOIN users u ON u.id=e.payer_user_id WHERE e.household_id=? AND e.period_id=? ORDER BY e.expense_date DESC, e.id DESC");
  $stmt->execute([$household_id,$period_id]);
  return $stmt->fetchAll();
}
function expense_shares_for($pdo, $expense_id) {
  $stmt = $pdo->prepare("SELECT user_id, amount_owed FROM expense_shares WHERE expense_id=?");
  $stmt->execute([$expense_id]);
  $res = [];
  foreach ($stmt as $row) $res[(int)$row['user_id']] = (float)$row['amount_owed'];
  return $res;
}
function split_equal_pennies($amount_pennies, $member_ids) {
  $n = max(1, count($member_ids));
  $q = intdiv($amount_pennies, $n);
  $r = $amount_pennies - $q*$n;
  $shares = array_fill_keys($member_ids, $q);
  $i=0; foreach ($member_ids as $uid) { if ($i<$r) $shares[$uid]+=1; $i++; }
  return $shares;
}
function compute_balances_for_period($pdo, $household_id, $period_id) {
  $members = household_members($pdo, $household_id);
  $ids = array_column($members, 'id');
  $balances_p = array_fill_keys($ids, 0);
  foreach (expenses_for_period($pdo, $household_id, $period_id) as $e) {
    $amount_p = (int) round(((float)$e['amount']) * 100);
    if ($amount_p===0) continue;
    $shares_p = [];
    if ($e['split_mode']==='custom') {
      $custom = expense_shares_for($pdo,$e['id']);
      $sum = 0;
      foreach ($custom as $uid=>$owed) { $p = (int) round(((float)$owed)*100); $shares_p[$uid]=$p; $sum+=$p; }
      $delta = $amount_p - $sum;
      if ($delta !== 0) {
        $tgt = $e['payer_user_id'] ?: ($ids[0] ?? null);
        if ($tgt !== null) $shares_p[$tgt] = ($shares_p[$tgt] ?? 0) + $delta;
      }
    } else {
      $shares_p = split_equal_pennies($amount_p, $ids);
    }
    if (!is_null($e['payer_user_id']) && isset($balances_p[(int)$e['payer_user_id']])) {
      $balances_p[(int)$e['payer_user_id']] += $amount_p;
    }
    foreach ($shares_p as $uid=>$p) {
      if (isset($balances_p[$uid])) $balances_p[$uid] -= $p;
    }
  }
  // FIX settlement signs
  $stmt = $pdo->prepare("SELECT * FROM settlements WHERE household_id=? AND period_id=?");
  $stmt->execute([$household_id,$period_id]);
  foreach ($stmt as $s) {
    $from=(int)$s['from_user_id']; $to=(int)$s['to_user_id']; $amt_p=(int)round(((float)$s['amount'])*100);
    if (isset($balances_p[$from])) $balances_p[$from]+= $amt_p;
    if (isset($balances_p[$to]))   $balances_p[$to]  -= $amt_p;
  }
  $out = [];
  foreach ($balances_p as $uid=>$p) $out[$uid] = round($p / 100.0, 2);
  return $out;
}
?>
