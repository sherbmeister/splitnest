<?php
function base32_encode_bytes(string $data): string {
  $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  $bits = '';
  foreach (str_split($data) as $char) $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
  $out = '';
  foreach (str_split($bits, 5) as $chunk) $out .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
  return $out;
}

function base32_decode_bytes(string $value): string {
  $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  $bits = '';
  $value = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $value));
  foreach (str_split($value) as $char) {
    $pos = strpos($alphabet, $char);
    if ($pos === false) return '';
    $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
  }
  $out = '';
  foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
  return $out;
}

function totp_code(string $secret, ?int $time = null): string {
  $counter = intdiv($time ?? time(), 30);
  $hash = hash_hmac('sha1', pack('N2', 0, $counter), base32_decode_bytes($secret), true);
  $offset = ord($hash[19]) & 0xf;
  $value = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;
  return str_pad((string)($value % 1000000), 6, '0', STR_PAD_LEFT);
}

function totp_verify(string $secret, string $code): bool {
  $code = preg_replace('/\D/', '', $code);
  if (strlen($code) !== 6) return false;
  foreach ([-1, 0, 1] as $window) if (hash_equals(totp_code($secret, time() + $window * 30), $code)) return true;
  return false;
}

function new_totp_secret(): string {
  return base32_encode_bytes(random_bytes(20));
}

function qr_url(string $data): string {
  return 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=' . rawurlencode($data);
}
?>
