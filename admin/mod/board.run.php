<?php
// Work board: move a request to another column (sets its status). Employees move only their own requests. Every move is logged.
if (!defined('SIGMA_DATA')) exit;
if ($act === 'board_move') {
  require_once __DIR__ . '/../../api/board-lib.php';
  $bid = preg_replace('/[^a-f0-9]/', '', (string)($_POST['id'] ?? '')); $to = (string)($_POST['to'] ?? ''); $bR = null;
  foreach (sigma_read('requests.jsonl') as $r) if (($r['id'] ?? '') === $bid) $bR = $r;
  if ($bR && (sg_me()['role'] ?? '') === 'employee' && ($bR['owner'] ?? '') !== (sg_me()['id'] ?? '')) $bR = null;
  if (!$bR) $msg = 'الطلب غير موجود.';
  else {
    $bR['status'] = sigma_status_of($bid); $bC = sd_contracts();
    [$okM, $why] = bd_check($bR, $to, $bC, !empty($_POST['confirm']), bd_has_money(sigma_json('quotes.json')[$bid] ?? [], $bid));
    if (!$okM) { $msg = $why === 'confirm' ? 'هذا النقل يحتاج إلى تأكيد. اضغط «تأكيد النقل».' : $why; if ($why === 'confirm') $GLOBALS['BD_ASK'] = ['id' => $bid, 'to' => $to]; }
    else {
      $fromL = BD_COLS[bd_col($bR, $bC)][0] ?? ''; sigma_status_set($bid, BD_COLS[$to][1], null, sg_me()['name'] ?? $who, 'لوحة العمل');
      sg_audit('نقل في لوحة العمل', (($bR['name'] ?? '') ?: 'عميل بدون اسم') . ' · ' . ($bR['no'] ?? ''), $fromL . ' ← ' . BD_COLS[$to][0]);
      $msg = 'تم نقل طلب ' . ((($bR['name'] ?? '') ?: 'بدون اسم')) . ' إلى «' . BD_COLS[$to][0] . '».';
    }
  }
}
