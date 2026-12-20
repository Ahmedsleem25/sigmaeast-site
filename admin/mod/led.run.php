<?php
// Accounts and custody: save a movement (new or edited), delete one (kept in the file, marked deleted), save an account.
// Edits and deletes need a reason; the old values stay in the record's history and every step is in the activity log.
if (!defined('SIGMA_DATA')) exit;
if (in_array($act, ['led_mv_save', 'led_mv_del', 'led_acc_save', 'led_acc_del'], true) && sg_is_admin()) {
  require_once __DIR__ . '/../../api/led-lib.php';
  $ldWho = sg_me()['name'] ?? $who; $LD = led_all(); $id = preg_replace('/[^a-f0-9]/', '', (string)($_POST['id'] ?? '')); $why = sigma_clean($_POST['why'] ?? '', 200);
  $nm = fn($aid) => $LD['acc'][$aid]['name'] ?? '';
  if ($act === 'led_mv_save') {
    $edit = $id !== '' && isset($LD['mv'][$id]) && empty($LD['mv'][$id]['del']);
    if ($edit && mb_strlen($why) < 3) $msg = 'اكتب سبب التعديل.';
    else {
      $in = $_POST; $D2 = $LD;
      foreach (['from', 'to'] as $f) { $t = sigma_clean($_POST[$f . '_name'] ?? '', 80); if ($t !== '') $in[$f] = led_acc_by_name($D2, $t, $ldWho); }
      [$m, $err] = led_mv_from($D2, $in);
      if (!$m) $msg = $err;
      elseif ($edit) {
        $old = $LD['mv'][$id]; $ch = [];
        foreach (['date', 'from', 'to', 'amount', 'type', 'note'] as $k) if ((string)$old[$k] !== (string)$m[$k]) $ch[$k] = $old[$k];
        if (!$ch) $msg = 'مفيش حاجة اتغيرت.';
        else { $D2['mv'][$id] = array_merge($old, $m); $D2['mv'][$id]['hist'][] = ['at' => date('c'), 'by' => $ldWho, 'why' => $why, 'old' => $ch];
          $LD = $D2; led_put($LD); $nm = fn($aid) => $D2['acc'][$aid]['name'] ?? ''; sg_audit('تعديل حركة حساب', $nm($m['from']) . ' ← ' . $nm($m['to']) . ' · ' . number_format($m['amount'], 2), 'السبب: ' . $why);
          $msg = 'تم تعديل الحركة. القيم اللي قبل التعديل محفوظة في سجلها.'; }
      } else {
        $nid = led_id(); $D2['mv'][$nid] = $m + ['id' => $nid, 'at' => date('c'), 'by' => $ldWho, 'hist' => []]; $LD = $D2; led_put($LD); $nm = fn($aid) => $D2['acc'][$aid]['name'] ?? '';
        sg_audit('تسجيل حركة حساب', $nm($m['from']) . ' ← ' . $nm($m['to']), number_format($m['amount'], 2) . ' ريال · ' . LED_TYPES[$m['type']] . ' · ' . $m['date']);
        $msg = 'تم تسجيل ' . LED_TYPES[$m['type']] . ' ' . number_format($m['amount'], 2) . ' ريال من ' . $nm($m['from']) . ' إلى ' . $nm($m['to']) . '.';
      }
    }
  } elseif ($act === 'led_mv_del') {
    if (!isset($LD['mv'][$id]) || !empty($LD['mv'][$id]['del'])) $msg = 'الحركة غير موجودة.';
    elseif (mb_strlen($why) < 3) $msg = 'اكتب سبب الحذف.';
    else { $m = $LD['mv'][$id]; $LD['mv'][$id]['del'] = ['at' => date('c'), 'by' => $ldWho, 'why' => $why]; led_put($LD);
      sg_audit('حذف حركة حساب', $nm($m['from']) . ' ← ' . $nm($m['to']) . ' · ' . number_format($m['amount'], 2), 'السبب: ' . $why);
      $msg = 'تم حذف الحركة من الأرصدة، ونسختها محفوظة في الملف وسجل النشاط.'; }
  } elseif ($act === 'led_acc_del') { // an account with no movements left; it moves to «gone» with who, when and why
    $live = array_filter(led_live($LD), fn($m) => $m['from'] === $id || $m['to'] === $id);
    if (!isset($LD['acc'][$id])) $msg = 'الحساب غير موجود.';
    elseif ($live) $msg = 'الحساب عليه ' . count($live) . ' حركة. احذف حركاته أو عدّلها لحساب تاني الأول.';
    elseif (mb_strlen($why) < 3) $msg = 'اكتب سبب الحذف.';
    else { $a = $LD['acc'][$id]; $LD['gone'][$id] = $a + ['del' => ['at' => date('c'), 'by' => $ldWho, 'why' => $why]]; unset($LD['acc'][$id]); led_put($LD); sg_audit('حذف حساب', $a['name'], 'السبب: ' . $why); $msg = 'تم حذف الحساب ' . $a['name'] . '، ونسخته محفوظة في الملف.'; $GLOBALS['LED_GONE'] = 1; }
  } else { // led_acc_save
    $edit = $id !== '' && isset($LD['acc'][$id]);
    $a = ['name' => sigma_clean($_POST['name'] ?? '', 80), 'kind' => isset(LED_KINDS[$_POST['kind'] ?? '']) ? $_POST['kind'] : 'person', 'open' => led_amount($_POST['open'] ?? '0') ?? null, 'open_on' => led_day($_POST['open_on'] ?? ''), 'note' => sigma_clean($_POST['note'] ?? '', 200)];
    if (trim((string)($_POST['open'] ?? '')) === '') $a['open'] = 0.0;
    // the carried balance is typed as an amount and «له» or «عليه» (Ahmed, 20 Dec 2026); «له» (the company owes him) is kept below zero
    if ($a['open'] !== null && isset($_POST['side'])) { $a['open'] = abs((float)$a['open']); if ($_POST['side'] === 'lah') $a['open'] = -$a['open']; }
    $dupe = array_filter($LD['acc'], fn($x, $k) => $k !== $id && mb_strtolower(trim($x['name'])) === mb_strtolower($a['name']), ARRAY_FILTER_USE_BOTH);
    if ($a['name'] === '') $msg = 'اكتب اسم الحساب.';
    elseif ($dupe) $msg = 'فيه حساب بنفس الاسم.';
    elseif ($a['open'] === null) $msg = 'اكتب الرصيد المرحّل بالأرقام.';
    elseif ($edit && mb_strlen($why) < 3) $msg = 'اكتب سبب التعديل.';
    elseif ($edit) { $old = $LD['acc'][$id]; $ch = []; foreach ($a as $k => $v) if ((string)($old[$k] ?? '') !== (string)$v) $ch[$k] = $old[$k] ?? '';
      if (!$ch) $msg = 'مفيش حاجة اتغيرت.';
      else { $LD['acc'][$id] = array_merge($old, $a); $LD['acc'][$id]['hist'][] = ['at' => date('c'), 'by' => $ldWho, 'why' => $why, 'old' => $ch]; led_put($LD);
        sg_audit('تعديل حساب', $a['name'], 'السبب: ' . $why); $msg = 'تم تعديل الحساب ' . $a['name'] . '.'; } }
    else { $nid = led_id(); $LD['acc'][$nid] = $a + ['id' => $nid, 'at' => date('c'), 'by' => $ldWho]; led_put($LD); sg_audit('إضافة حساب', $a['name'], 'رصيد مرحّل ' . number_format($a['open'], 2)); $msg = 'تم إضافة الحساب ' . $a['name'] . '.'; }
  }
}
