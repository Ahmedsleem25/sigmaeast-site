<?php
if (!defined('SIGMA_DATA')) exit;
if ($_GET['file'] === 'ctr' && can('ctr')) { $c = sd_contracts()[preg_replace('/[^a-f0-9]/', '', $_GET['c'] ?? '')] ?? null; $u = $c['uploads'][(int)($_GET['u'] ?? -1)] ?? null; if ($u) { sg_audit('تنزيل عقد موقع', $c['no'], $u['o']); files_send($u['n'], $c['no'] . '-' . $u['o']); } }
// handover records: the signed scan, photos, and the printable record the client signs on paper
if (in_array($_GET['file'], ['ho', 'hos', 'hop'], true) && can('ctr')) {
  $c = sd_contracts()[preg_replace('/[^a-f0-9]/', '', $_GET['c'] ?? '')] ?? null; $h = $c ? (ho_list($c)[preg_replace('/[^a-f0-9]/', '', $_GET['h'] ?? '')] ?? null) : null;
  if (!$h) { http_response_code(404); exit('المحضر غير موجود.'); }
  if ($_GET['file'] === 'hos' && !empty($h['signed'])) { sg_audit('تنزيل محضر موقع', $c['no'], $h['no']); files_send($h['signed']['n'], $h['no'] . '-' . $h['signed']['o']); }
  if ($_GET['file'] === 'hop' && ($p = $h['photos'][(int)($_GET['i'] ?? -1)] ?? null)) files_send($p['n'], $p['o']);
  if ($_GET['file'] === 'ho') {
    $out = $h['pair'] ? (ho_list($c)[$h['pair']] ?? null) : null; $E = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $row = null; foreach ($c['eqs'] ?? [] as $r) if ($r['eq'] === $h['eq']) $row = $r;
    header('Content-Type: text/html; charset=utf-8'); header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; img-src 'self' data:");
    ?><!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><title><?= $E($h['no']) ?> · <?= HO_DIR[$h['dir']] ?></title>
<style>@page{size:A4;margin:14mm}body{font-family:Tahoma,Arial,sans-serif;color:#111;font-size:13px;line-height:1.6;margin:0 auto;max-width:182mm}
h1{font-size:19px;margin:0}header{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid #111;padding-bottom:8px;margin-bottom:12px}
.mu{color:#555;font-size:12px}table{width:100%;border-collapse:collapse;margin:8px 0}th,td{border:1px solid #999;padding:5px 7px;text-align:right;vertical-align:top}th{background:#f1f1f1;width:30%}
.en{direction:ltr;unicode-bidi:embed}.sig{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin-top:22px}.sig div{border:1px solid #999;padding:10px;min-height:90px}
.warn{border:1px solid #b00;padding:6px 9px;color:#900}.np{margin:14px 0}@media print{.np{display:none}}</style></head><body>
<p class="np"><button onclick="print()">طباعة / حفظ PDF</button></p>
<header><div><h1>محضر <?= $h['dir'] === 'out' ? 'تسليم معدة للعميل' : 'استلام معدة من العميل' ?></h1><div class="mu"><?= $E(SD_CO_AR) ?> · السجل التجاري <span class="en"><?= SD_CR ?></span> · الرقم الضريبي <span class="en"><?= SD_TAX ?></span></div></div>
<div style="text-align:left"><b class="en"><?= $E($h['no']) ?></b><div class="mu">عقد <span class="en"><?= $E($c['no']) ?></span> · عرض <span class="en"><?= $E($c['qno']) ?></span></div></div></header>
<table><tr><th>العميل</th><td><?= $E($c['req']['name'] ?? '') ?></td></tr><tr><th>موقع العمل</th><td><?= $E(trim(($c['req']['city'] ?? '') . ' ' . ($c['req']['site'] ?? ''))) ?></td></tr>
<tr><th>المعدة</th><td><span class="en"><?= $E($h['eq'] ?: '—') ?></span> <?= $E($row['name'] ?? '') ?><?= !empty($row['chassis']) ? ' · رقم الهيكل <span class="en">' . $E($row['chassis']) . '</span>' : '' ?></td></tr>
<tr><th>التاريخ والوقت</th><td class="en" style="text-align:right"><?= $E($h['date'] . ($h['time'] ? ' ' . $h['time'] : '')) ?></td></tr>
<tr><th>قراءة عداد الساعات</th><td><span class="en"><?= $E($h['hours']) ?></span><?= $out ? ' · عند التسليم <span class="en">' . $E($out['hours']) . '</span> · ساعات العمل <span class="en">' . $E(qs_num($h['used'] ?? 0)) . '</span>' : '' ?></td></tr>
<tr><th>مستوى الديزل</th><td><?= $E(ho_diesel_label($h['diesel'])) ?><?= $out ? ' · عند التسليم ' . $E(ho_diesel_label($out['diesel'])) : '' ?></td></tr></table>
<table><tr><th>البند</th><td><b>الحالة</b></td><td><b>الملاحظة</b></td></tr><?php foreach (HO_CHK as $k => $l) { $x = $h['chk'][$k] ?? ['ok', '']; echo '<tr><th>' . $l . '</th><td>' . ($x[0] === 'issue' ? 'عليه ملاحظة' : 'سليم') . '</td><td>' . $E($x[1]) . '</td></tr>'; } ?></table>
<?php if ($h['issues']) echo '<p class="warn">ملاحظات لم تكن موجودة عند التسليم: ' . $E(implode('؛ ', $h['issues'])) . '</p>'; ?>
<?php if ($h['cond'] !== '') echo '<p><b>ملاحظات عامة:</b> ' . $E($h['cond']) . '</p>'; ?>
<p class="mu">يقر الطرفان بصحة ما ورد أعلاه عن حالة المعدة وقراءة العداد ومستوى الديزل وقت <?= $h['dir'] === 'out' ? 'التسليم' : 'الاستلام' ?>.</p>
<div class="sig"><div><b>عن سجما</b><br><?= $E($h['by']) ?><br><br>التوقيع:</div><div><b>عن العميل</b><br><?= $E($h['rcv']) ?><?= $h['rcv_role'] ? ' · ' . $E($h['rcv_role']) : '' ?><br><br>التوقيع:</div></div>
</body></html><?php exit;
  }
  http_response_code(404); exit('الملف غير موجود.');
}
