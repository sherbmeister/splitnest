<?php
function log_event($pdo, $user, $action, $entity=null, $entity_id=null, $details=null) {
  try {
    $uid = $user['id'] ?? null;
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $stmt = $pdo->prepare("INSERT INTO logs (user_id, action, entity, entity_id, details, ip) VALUES (?,?,?,?,?,?)");
    $stmt->execute([$uid, $action, $entity, $entity_id, $details, $ip]);
  } catch (Exception $e) {
    // don't break UI if logging fails
  }
}
?>
