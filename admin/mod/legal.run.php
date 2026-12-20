<?php
// Legal action on a client: set the stage and add a dated event in one step, or delete an event with a reason (kept, marked deleted).
if (!defined('SIGMA_DATA')) exit;
if (in_array($act, ['legal_save', 'legal_ev_del'], true) && sg_is_admin()) {
  require_once __DIR__ . '/../../api/legal-lib.php';
  $lgW = sg_me()['name'] ?? $who; $cid = preg_replace('/[^a-f0-9]/', '', (string)($_POST['cid'] ?? '')); $CLS = crm_clients(); $LG2 = legal_all();
  if (!isset($CLS[$cid])) $msg = 'العميل غير موجود.';
  elseif ($act === 'legal_save') {
    $st = (string)($_POST['st'] ?? ''); $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['date'] ?? '')) ? $_POST['date'] : ''; $txt = sigma_clean($_POST['text'] ?? '', 400);
    $r = $LG2[$cid] ?? ['st' => '', 'ev' => [], 'hist' => []];
    if ($st !== '' && !isset(LEGAL_ST[$st])) $msg = 'اختار حالة صحيحة.';
    elseif ($st === ($r['st'] ?? '') && $txt === '') $msg = 'اكتب الحدث أو غيّر الحالة.';
    elseif ($txt !== '' && $date === '') $msg = 'اكتب تاريخ الحدث.';
    else {
      if ($st !== ($r['st'] ?? '')) { $r['hist'][] = ['at' => date('c'), 'by' => $lgW, 'old' => $r['st'] ?? '', 'new' => $st]; $r['st'] = $st; }
      if ($txt !== '') $r['ev'][] = ['id' => bin2hex(random_bytes(5)), 'date' => $date, 'text' => $txt, 'st' => $st, 'at' => date('c'), 'by' => $lgW];
      $r['upd'] = date('c'); $LG2[$cid] = $r; legal_put($LG2);
      sg_audit('إجراء قضائي', $CLS[$cid]['name'], ($st !== '' ? LEGAL_ST[$st][0] : 'بدون إجراء') . ($txt !== '' ? ' · ' . $date . ' · ' . mb_substr($txt, 0, 80) : ''));
      $msg = 'تم حفظ الإجراء القضائي للعميل ' . $CLS[$cid]['name'] . '.';
    }
  } else {
    $eid = preg_replace('/[^a-f0-9]/', '', (string)($_POST['eid'] ?? '')); $why = sigma_clean($_POST['why'] ?? '', 200); $ix = null;
    foreach ((array)($LG2[$cid]['ev'] ?? []) as $i => $e) if ($e['id'] === $eid && empty($e['del'])) $ix = $i;
    if ($ix === null) $msg = 'الحدث غير موجود.';
    elseif (mb_strlen($why) < 3) $msg = 'اكتب سبب الحذف.';
    else { $LG2[$cid]['ev'][$ix]['del'] = ['at' => date('c'), 'by' => $lgW, 'why' => $why]; legal_put($LG2); sg_audit('حذف حدث قضائي', $CLS[$cid]['name'], 'السبب: ' . $why); $msg = 'تم حذف الحدث، ونسخته محفوظة.'; }
  }
}
