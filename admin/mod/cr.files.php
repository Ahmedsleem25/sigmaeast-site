<?php
if (!defined('SIGMA_DATA')) exit;
// the commercial register file of a request: the team member who may open the request, or anyone with the clients permission
if ($_GET['file'] === 'cr' && (can('req') || can('co'))) {
  require_once __DIR__ . '/../../api/cr-lib.php';
  $id = preg_replace('/[^a-f0-9]/', '', $_GET['q'] ?? ''); $d = cr_get($id); $me = sg_me(); $own = '';
  foreach (crm_all_requests() as $x) if (($x['id'] ?? '') === $id) $own = $x['owner'] ?? '';
  if ($d && (($me['role'] ?? '') !== 'employee' || $own === ($me['id'] ?? ''))) {
    $h = isset($_GET['h']) ? (int)$_GET['h'] : -1; $f = $h >= 0 ? ($d['hist'][$h]['file'] ?? null) : $d['file'];
    if ($f) { if (!isset($_GET['bg'])) sg_audit('فتح سجل تجاري', $id, $f['o']); files_send($f['n'], 'CR-' . $f['o']); }
  }
}
