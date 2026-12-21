<?php
// The delete box for a test contract ($pgKind 'c') or a request with its quote ($pgKind 'q'): lists exactly what goes with it before anything happens.
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/purge-lib.php'; require_once __DIR__ . '/../../api/legacy-lib.php'; require_once __DIR__ . '/../../api/partners-lib.php';
$pgBox = function ($kind, $id, $no, $action) use ($hid) {
  global $cxMsg;
  $P = pg_plan($kind, $id); $act = $kind === 'c' ? 'c_del' : 'q_del'; $w = $kind === 'c' ? 'العقد' : 'الطلب';
  $o = '<section class="card" id="' . ($kind === 'c' ? 'cdel' : 'qdel') . '"><h2>حذف ' . ($kind === 'c' ? 'العقد' : 'الطلب وعرض السعر') . ' <span class="mu">' . ($kind === 'c' ? 'للعقود التجريبية' : 'للطلبات التجريبية') . '</span></h2>';
  if (($cxMsg[0] ?? '') === $act) $o .= '<p class="msg e" style="margin:0 0 10px">' . e($cxMsg[1]) . '</p>';
  if (isset($P['err'])) return $o . '<p class="msg e" style="margin:0">' . e($P['err']) . '</p></section>';
  $o .= '<p style="margin:0 0 6px">ما سيُحذف معه:</p><ul class="pgl" style="margin:0 0 10px;padding-inline-start:20px;font-size:14px">';
  foreach (pg_lines($P) as $l) $o .= '<li>' . e($l) . '</li>';
  $o .= '</ul><p class="mu" style="margin:0 0 10px;font-size:13px">تُحفظ نسخة من كل ذلك في السجل، ولا تتكرر الأرقام.' . ($kind === 'c' ? ' المعدات التي ما زالت لدى العميل بهذا العقد تعود متاحة.' : '') . '</p>';
  $o .= '<form method="post" class="form" style="align-items:end" action="' . e($action) . '">' . $hid($act) . '<input type="hidden" name="' . ($kind === 'c' ? 'c' : 'id') . '" value="' . e($id) . '">';
  $o .= '<label>للتأكيد اكتب رقم ' . $w . ': <b dir="ltr">' . e($no) . '</b><input name="confirm_no" dir="ltr" autocomplete="off" autocapitalize="characters" spellcheck="false"></label>';
  $o .= '<label>سبب الحذف (مثلاً: ' . ($kind === 'c' ? 'عقد تجربة' : 'طلب تجربة') . ')<input name="why" maxlength="300"></label>';
  return $o . '<div class="acts"><button class="s dg">حذف ' . ($kind === 'c' ? 'العقد' : 'الطلب وعرض السعر') . '</button></div></form></section>';
};
