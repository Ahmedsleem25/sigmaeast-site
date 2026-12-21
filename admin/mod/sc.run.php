<?php
// counts per category for the website's total (Ahmed, Dec 16 2026)
if (!defined('SIGMA_DATA')) exit;
if ($act === 'sc_save') {
  $old = fl_site_counts(); $new = []; $bad = '';
  foreach (FL_SITE_CATS as $k => $x) {
    $v = trim((string)($_POST['sc_' . $k] ?? ''));
    if ($v === '') continue;
    if (!preg_match('/^\d{1,3}$/', $v)) { $bad = 'اكتب عدداً صحيحاً من 0 إلى 999 لـ' . $x[0] . '.'; break; }
    $new[$k] = (int)$v;
  }
  if ($bad) $msg = $bad;
  else {
    sigma_json_put('site-counts.json', $new);
    $chg = []; foreach (FL_SITE_CATS as $k => $x) if (($old[$k] ?? null) !== ($new[$k] ?? null)) $chg[] = $x[0] . ': ' . ($old[$k] ?? '—') . ' ← ' . ($new[$k] ?? '—');
    $t = fl_site_total();
    sg_audit('أعداد الفئات في الموقع', $t === null ? 'بدون أعداد' : 'الإجمالي ' . $t, $chg ? implode(' · ', $chg) : 'بدون تغيير');
    $msg = $t === null ? 'حُفظت. لا توجد أعداد مكتوبة، فالموقع يعرض عدد المعدات المسجلة.' : 'حُفظت أعداد الفئات. إجمالي المعدات في الموقع: ' . $t . '.';
  }
}
