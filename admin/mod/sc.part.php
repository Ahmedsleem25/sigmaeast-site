<?php
if (!defined('SIGMA_DATA')) exit;
// the count of each category, and the total the website shows
$scBox = function ($canEdit) use ($hid) {
  $c = fl_site_counts(); $reg = fl_site_registered(); $t = fl_site_total();
  $h = '<section class="card" id="sc"><h2>العدد في الموقع</h2><p class="mu" style="margin:-4px 0 12px">اكتب عدد كل فئة عند سجما. إجمالي المعدات في الموقع = مجموع هذه الأعداد، ويُحسب طقم الأسفلت 3 معدات (فرادة + رصاصة استيل + رصاصة كفرات). هذا منفصل عن سجل المعدات أدناه، والرقم الرمادي بجانب كل فئة هو المسجل فيه للمقارنة. إذا تركت كل الخانات فارغة، يعرض الموقع عدد المعدات المسجلة.</p>';
  $h .= $canEdit ? '<form method="post">' . $hid('sc_save') : '<div>';
  $h .= '<div class="grid2" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:10px">';
  foreach (FL_SITE_CATS as $k => $x) {
    $v = isset($c[$k]) ? (string)$c[$k] : '';
    $h .= '<label><span>' . e($x[0]) . '</span><input type="number" name="sc_' . $k . '" min="0" max="999" inputmode="numeric" value="' . e($v) . '"' . ($canEdit ? '' : ' disabled') . '><small class="mu">المسجل: <span class="num">' . (int)$reg[$k] . '</span>' . ($k === 'asph' ? ' طقم' : '') . '</small></label>';
  }
  $h .= '</div><p style="margin:12px 0 0">إجمالي المعدات في الموقع: <b class="num" id="scT">' . ($t === null ? '—' : $t) . '</b>' . ($t === null ? ' <span class="mu">(يعرض المسجل: ' . count(array_filter(fl_eq(), 'is_array')) . ')</span>' : '') . '</p>';
  return $h . ($canEdit ? '<p style="margin:10px 0 0"><button class="btn">حفظ الأعداد</button></p></form>' : '</div>') . '</section>';
};
