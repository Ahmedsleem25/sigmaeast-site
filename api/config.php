<?php
// Sigma site backend settings. Change the admin password from the dashboard.
define('SIGMA_DATA', __DIR__ . '/data');
define('SIGMA_PW_FILE', SIGMA_DATA . '/admin.hash');
define('SIGMA_DEFAULT_HASH', '$2y$10$WcwSgvqAeZU5UYGIthR/Mum77/S76QhIPnrvMolaQ2g760c4joQc.');
date_default_timezone_set('Asia/Riyadh');
if (!is_dir(SIGMA_DATA)) { @mkdir(SIGMA_DATA, 0750, true); }
if (!file_exists(SIGMA_DATA . '/.htaccess')) { @file_put_contents(SIGMA_DATA . '/.htaccess', "Require all denied\nDeny from all\n"); }
function sigma_hash() { return file_exists(SIGMA_PW_FILE) ? trim(file_get_contents(SIGMA_PW_FILE)) : SIGMA_DEFAULT_HASH; }
function sigma_read($name) {
  $f = SIGMA_DATA . '/' . $name; $out = [];
  if (!file_exists($f)) return $out;
  foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) { $r = json_decode($l, true); if ($r) $out[] = $r; }
  return $out;
}
function sigma_append($name, $rec) { file_put_contents(SIGMA_DATA . '/' . $name, json_encode($rec, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX); }
function sigma_clean($s, $n = 200) { return mb_substr(trim(strip_tags((string)$s)), 0, $n); }
