<?php
if (!defined('SIGMA_DATA')) exit;
// a commercial register uploaded from the clients page: anyone with the clients permission; an employee only for his own clients or uploads
if ($_GET['file'] === 'crc' && can('co')) {
  require_once __DIR__ . '/../../api/cr-lib.php';
  $k = preg_replace('/[^a-f0-9]/', '', $_GET['d'] ?? ''); $d = cr_get($k, CR_CL); $me = sg_me();
  if ($d) {
    $mine = ($me['role'] ?? '') !== 'employee' || (($d['cid'] ?? '') !== '' ? ((crm_clients()[$d['cid']]['owner'] ?? '') === ($me['id'] ?? '')) : (($d['uid'] ?? '') === ($me['id'] ?? '')));
    $h = isset($_GET['h']) ? (int)$_GET['h'] : -1; $f = $h >= 0 ? ($d['hist'][$h]['file'] ?? null) : $d['file'];
    if ($mine && $f) { if (!isset($_GET['bg'])) sg_audit('فتح سجل تجاري', $k, $f['o']); files_send($f['n'], 'CR-' . $f['o']); }
  }
}
