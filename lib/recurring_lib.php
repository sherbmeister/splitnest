<?php
function active_members($pdo, $household_id) {
  $stmt=$pdo->prepare("SELECT u.* FROM household_members hm JOIN users u ON u.id=hm.user_id WHERE hm.household_id=? AND hm.is_active=1 ORDER BY u.name");
  $stmt->execute([$household_id]);
  return $stmt->fetchAll();
}
function split_equal_pennies($amount_pennies, $member_ids) {
  $n = max(1, count($member_ids));
  $q = intdiv($amount_pennies, $n);
  $r = $amount_pennies - $q*$n;
  $shares = array_fill_keys($member_ids, $q);
  $i = 0; foreach ($member_ids as $uid) { if ($i < $r) $shares[$uid] += 1; $i++; }
  return $shares;
}
function apply_recurring_rules($pdo, $household_id, $period_id) {
  $rules = $pdo->prepare("SELECT * FROM recurring_rules WHERE household_id=? AND is_active=1");
  $rules->execute([$household_id]);
  $insE = $pdo->prepare("INSERT INTO expenses (household_id,period_id,payer_user_id,amount,category,description,split_mode,expense_date) VALUES (?,?,?,?,?,?,?,?)");
  $insS = $pdo->prepare("INSERT INTO expense_shares (expense_id,user_id,amount_owed) VALUES (?,?,?)");
  $insRA = $pdo->prepare("INSERT INTO recurring_applied (period_id, expense_id) VALUES (?,?)");
  $members = active_members($pdo,$household_id);
  $member_ids = array_column($members, 'id');
  $today = (new DateTime())->format('Y-m-d');
  foreach ($rules as $r) {
    $insE->execute([$household_id,$period_id,$r['payer_user_id'],$r['amount'],$r['category'],$r['description'],$r['split_mode'],$today]);
    $eid = $pdo->lastInsertId();
    $insRA->execute([$period_id,$eid]);
    if ($r['split_mode']==='custom') {
      $sh = $pdo->prepare("SELECT user_id, amount_owed FROM recurring_rule_shares WHERE rule_id=?");
      $sh->execute([$r['id']]);
      foreach ($sh as $row) {
        $insS->execute([$eid,(int)$row['user_id'],round((float)$row['amount_owed'],2)]);
      }
    } else {
      $amount_p = (int) round(((float)$r['amount']) * 100);
      $shares = split_equal_pennies($amount_p, $member_ids);
      foreach ($shares as $uid=>$p) { $insS->execute([$eid,$uid,$p/100.0]); }
    }
  }
}
?>
