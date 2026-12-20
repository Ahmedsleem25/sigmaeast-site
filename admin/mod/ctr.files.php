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
    header('Content-Type: text/html; charset=utf-8'); header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'unsafe-inline'; img-src 'self' data:");
    sd_co_use($c['co'] ?? null); $T = sd_txt('ar'); $isOut = $h['dir'] === 'out'; $title = 'محضر ' . ($isOut ? 'تسليم معدة للعميل' : 'استلام معدة من العميل');
    $kick = 'محضر التسليم والاستلام · <span class="en">' . $E($h['no']) . '</span>';
    ?><!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $E($h['no']) ?> · <?= HO_DIR[$h['dir']] ?></title>
<link href="https://fonts.googleapis.com/css2?family=Readex+Pro:wght@300;400;500;600;700&family=Montserrat:wght@500;600&display=swap" rel="stylesheet">
<style><?= sd_css() ?>
.kv th{width:28%;color:var(--mu);font-weight:500;border-bottom:1px solid var(--ln);font-size:12.5px}.kv tr:first-child th,.kv tr:first-child td{border-top:2px solid var(--ink)}
.ok{color:#05603a;font-weight:500}.is{color:#b42318;font-weight:600}.warn{border-inline-start:3px solid #b42318;background:#fef3f2;padding:8px 12px;color:#7a271a;margin:10px 0}
.ph{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}.ph img{width:100%;height:150px;object-fit:cover;border:1px solid var(--ln)}
.sig>div{min-height:110px}.sig b{color:var(--ink)}</style></head><body>
<div class="bar noprint"><button onclick="print()">حفظ PDF / طباعة</button></div>
<div class="doc" lang="ar" dir="rtl">
<?= sd_head($T, 'ar', 'محضر التسليم والاستلام', $kick, $title, $isOut ? 'Equipment Handover Record' : 'Equipment Return Record') ?>
<div class="meta">
 <div><span>رقم المحضر</span><b class="en"><?= $E($h['no']) ?></b></div><div><span>رقم العقد</span><b class="en"><?= $E($c['no']) ?></b></div>
 <div><span>مرجع عرض السعر</span><b class="en"><?= $E($c['qno']) ?></b></div><div><span>التاريخ والوقت</span><b><?= $E(sg_ar_dates($h['date'])) ?><?= $h['time'] ? ' · <span class="en">' . $E($h['time']) . '</span>' : '' ?></b></div>
</div>
<table class="kv"><tr><th>العميل (المستأجر)</th><td><?= $E($c['req']['name'] ?? '') ?></td></tr><tr><th>موقع العمل</th><td><?= $E(trim(($c['req']['city'] ?? '') . ' ' . ($c['req']['site'] ?? ''))) ?></td></tr>
<tr><th>المعدة</th><td><span class="en"><?= $E($h['eq'] ?: '—') ?></span> <?= $E($row['name'] ?? '') ?><?= !empty($row['chassis']) ? ' · رقم الهيكل <span class="en">' . $E($row['chassis']) . '</span>' : '' ?></td></tr>
<tr><th>قراءة عداد الساعات</th><td><b class="en"><?= $E($h['hours']) ?></b><?= $out ? ' · عند التسليم <span class="en">' . $E($out['hours']) . '</span> · ساعات العمل <span class="en">' . $E(qs_num($h['used'] ?? 0)) . '</span>' : '' ?></td></tr>
<tr><th>مستوى الديزل</th><td><b><?= $E(ho_diesel_label($h['diesel'])) ?></b><?= $out ? ' · عند التسليم ' . $E(ho_diesel_label($out['diesel'])) : '' ?></td></tr></table>
<h2>حالة المعدة</h2>
<table><tr><th>البند</th><th>الحالة</th><th>الملاحظة</th></tr><?php foreach (HO_CHK as $k => $l) { $x = $h['chk'][$k] ?? ['ok', '']; echo '<tr><td>' . $l . '</td><td>' . ($x[0] === 'issue' ? '<span class="is">توجد ملاحظة</span>' : '<span class="ok">سليم</span>') . '</td><td>' . $E($x[1]) . '</td></tr>'; } ?></table>
<?php if ($h['issues']) echo '<p class="warn">ملاحظات لم تكن موجودة عند التسليم: ' . $E(implode('؛ ', $h['issues'])) . '</p>'; ?>
<?php if ($h['cond'] !== '') echo '<h2>ملاحظات عامة</h2><p style="color:var(--tx)">' . $E($h['cond']) . '</p>'; ?>
<?php if ($h['photos']) { echo '<h2>صور حالة المعدة</h2><div class="ph">'; foreach ($h['photos'] as $pi => $_) echo '<img src="?file=hop&amp;c=' . $E($c['id']) . '&amp;h=' . $E($h['id']) . '&amp;i=' . (int)$pi . '" alt="صورة ' . ($pi + 1) . '">'; echo '</div>'; } ?>
<h2>الإقرار</h2>
<p style="color:var(--tx)">يقر الطرفان بصحة ما ورد في هذا المحضر عن حالة المعدة وقراءة عداد الساعات ومستوى الديزل وقت <?= $isOut ? 'التسليم' : 'الاستلام' ?>، ويُعد هذا المحضر جزءاً من العقد رقم <span class="en"><?= $E($c['no']) ?></span>.</p>
<div class="sig"><div><b>عن سجما (المؤجر)</b><br><?= $E($h['by']) ?><br><br>التوقيع:</div><div><b>عن العميل (المستأجر)</b><br><?= $E($h['rcv']) ?><?= $h['rcv_role'] ? ' · ' . $E($h['rcv_role']) : '' ?><br><br>التوقيع:</div></div>
<?= sd_ft($T, 'ar') ?>
</div>
</body></html><?php exit;
  }
  http_response_code(404); exit('الملف غير موجود.');
}
