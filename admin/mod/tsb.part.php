<?php
// A blank monthly timesheet to print and hand to the driver (Ahmed, 20 Dec 2026: «طباعه تيم شيت بالشهر فاضي فيه بيانات المعدة
// والسواق واسم المستاجر والمشروع لكي نعطي للسائق»). The header is filled from what the site already has for that machine in that
// month (its details, the driver linked to it, the rental booking's client and site); each can be typed over before printing.
// One empty line per day for the driver to fill by hand. Reads only.
if (!defined('SIGMA_DATA')) exit;
$bEq = $eq[$fEq] ?? null; $days = (int)date('t', strtotime($ym . '-01')); $AR_D = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
$bIn = fn($k, $n = 120) => trim(sigma_clean((string)($_GET[$k] ?? ''), $n));
$rent = null; $drvId = '';
if ($bEq) for ($i = 1; $i <= $days; $i++) { $day = $ym . '-' . str_pad((string)$i, 2, '0', STR_PAD_LEFT);
  if (!$rent) $rent = ts_rental($fEq, $day, $eq); if ($drvId === '') $drvId = ts_link_driver($fEq, $day, '08:00', '', $links); if ($rent && $drvId !== '') break; }
if ($fDrv !== '' && isset($dr[$fDrv])) $drvId = $fDrv;
$bClient = $bIn('cl') !== '' ? $bIn('cl') : (string)($rent['client'] ?? ''); $bSite = $bIn('site') !== '' ? $bIn('site') : (string)($rent['site'] ?? '');
$bCtr = (string)($rent['ctr_no'] ?? ''); $bSup = $bIn('sup', 80); $D = $drvId !== '' ? ($dr[$drvId] ?? null) : null; $co = function_exists('sd_co_all') ? sd_co_all() : ['co_ar' => 'سجما', 'co_en' => '', 'cr' => '', 'addr_ar' => ''];
$exc = ($bEq['kind'] ?? '') === 'excavator'; $std = ts_std(); ?>
<header class="top noprint"><div class="tt"><h1>تايم شيت شهري فاضي</h1><p>ورقة للسواق يملاها بإيده كل يوم. البيانات اللي فوق بتتملى من المعدة والسواق المربوط بيها وحجز الإيجار في الشهر ده، وتقدر تكتب فوقها قبل الطباعة.</p></div><a class="btn gh" href="?p=ts&amp;v=month&amp;m=<?= e($ym) ?>">رجوع للتايم شيت</a></header>
<main class="body">
<form method="get" class="card form noprint" style="align-items:end"><input type="hidden" name="p" value="ts"><input type="hidden" name="v" value="blank">
 <label>المعدة<select name="eq" required><?= $eqOpts($fEq) ?></select></label>
 <label>الشهر<input type="month" name="m" value="<?= e($ym) ?>" required></label>
 <label>السواق<select name="drv"><option value="">السواق المربوط بالمعدة</option><?php foreach ($dr as $x) if ($x['status'] !== 'off' || $x['id'] === $drvId) echo '<option value="' . e($x['id']) . '"' . ($fDrv === $x['id'] ? ' selected' : '') . '>' . e($x['code'] . ' · ' . $x['name']) . '</option>'; ?></select></label>
 <label>المستأجر<input name="cl" value="<?= e($bIn('cl')) ?>" placeholder="<?= e($rent['client'] ?? 'من حجز الإيجار') ?>" maxlength="120"></label>
 <label>المشروع / الموقع<input name="site" value="<?= e($bIn('site')) ?>" placeholder="<?= e($rent['site'] ?? 'من حجز الإيجار') ?>" maxlength="120"></label>
 <label>مشرف المستأجر<input name="sup" value="<?= e($bSup) ?>" placeholder="اختياري" maxlength="80"></label>
 <p class="acts" style="margin:0"><button>عرض الورقة</button><?php if ($bEq) echo ' <button type="button" class="s" onclick="window.print()">طباعة أو حفظ PDF</button>'; ?></p></form>
<?php if (!$bEq) { echo '<p class="mu noprint">اختار المعدة والشهر عشان تظهر الورقة.</p></main>'; return; } ?>
<article class="tsb">
<header class="tsbh"><div><b><?= e($co['co_ar']) ?></b><small class="en"><?= e($co['co_en']) ?></small><small><?= e($co['addr_ar']) ?></small></div><div class="tsbt"><h1>تايم شيت شهري</h1><p><?= e($mLabel($ym)) ?></p></div><img src="../logo-lg.webp" alt=""></header>
<table class="tsbi"><tr><th>المعدة</th><td><b class="en"><?= e($bEq['code']) ?></b> · <?= e($bEq['name'] !== '' ? $bEq['name'] : (FL_KINDS[$bEq['kind']] ?? '')) ?><small><?= e(trim((FL_KINDS[$bEq['kind']] ?? '') . ' · ' . trim(($bEq['brand'] ?? '') . ' ' . ($bEq['model'] ?? '')), ' ·')) ?></small></td>
 <th>رقم الهيكل / اللوحة</th><td class="en"><?= e(($bEq['chassis'] ?? '') . (($bEq['plate'] ?? '') !== '' ? ' · ' . $bEq['plate'] : '')) ?></td></tr>
<tr><th>السواق</th><td><?= $D ? e($D['name']) . ' <small class="en">' . e($D['code']) . '</small>' : '<span class="tsbl"></span>' ?></td><th>جوال السواق</th><td class="en"><?= $D && ($D['phone'] ?? '') !== '' ? e($D['phone']) : '<span class="tsbl"></span>' ?></td></tr>
<tr><th>المستأجر</th><td><?= $bClient !== '' ? e($bClient) : '<span class="tsbl"></span>' ?></td><th>المشروع / الموقع</th><td><?= $bSite !== '' ? e($bSite) : '<span class="tsbl"></span>' ?></td></tr>
<tr><th>رقم العقد</th><td class="en"><?= $bCtr !== '' ? e($bCtr) : '<span class="tsbl"></span>' ?></td><th>مشرف المستأجر</th><td><?= $bSup !== '' ? e($bSup) : '<span class="tsbl"></span>' ?></td></tr></table>
<table class="tsbd"><thead><tr><th>اليوم</th><th>التاريخ</th><th>من</th><th>إلى</th><th>ساعات العمل</th><th>إضافي</th><th>انتظار / توقف</th><?= $exc ? '<th>الدقاق / الباكت</th>' : '' ?><th>ملاحظات</th><th>توقيع السواق</th><th>توقيع المشرف</th></tr></thead><tbody>
<?php for ($i = 1; $i <= $days; $i++) { $day = $ym . '-' . str_pad((string)$i, 2, '0', STR_PAD_LEFT); $w = (int)date('w', strtotime($day));
  echo '<tr' . ($w === 5 ? ' class="fri"' : '') . '><td>' . $AR_D[$w] . '</td><td class="en">' . date('d/m', strtotime($day)) . '</td><td></td><td></td><td></td><td></td><td></td>' . ($exc ? '<td></td>' : '') . '<td></td><td></td><td></td></tr>'; } ?>
</tbody><tfoot><tr><th colspan="4">الإجمالي</th><td></td><td></td><td></td><?= $exc ? '<td></td>' : '' ?><td colspan="3"></td></tr></tfoot></table>
<p class="tsbn">يوم العمل الأساسي <?= e(ts_fmt($std)) ?> ساعات، وما زاد عنها ساعات إضافية. يوقّع السواق ومشرف المستأجر على كل يوم، ويعتمد المستأجر التايم شيت خلال 48 ساعة من نهاية الشهر الميلادي أو من انتهاء العمل في المشروع.</p>
<div class="tsbs"><div><b>السواق</b><span>الاسم والتوقيع</span></div><div><b>مشرف المستأجر</b><span>الاسم والتوقيع والختم</span></div><div><b><?= e($co['co_ar']) ?></b><span>الاعتماد</span></div></div>
</article></main>
<style>.tsb{background:#fff;color:#141517;max-width:900px;margin:0 auto;padding:22px 26px;border:1px solid #e3e7ee;border-radius:12px}
.tsbh{display:flex;justify-content:space-between;align-items:center;gap:16px;border-bottom:2px solid #13263f;padding-bottom:10px}.tsbh>div:first-child{display:flex;flex-direction:column;gap:2px}.tsbh b{font-size:16px;color:#13263f}.tsbh small{color:#555;font-size:11px}.tsbh img{height:72px}
.tsbt{text-align:center}.tsbt h1{margin:0;font-size:20px;color:#13263f}.tsbt p{margin:2px 0 0;font-size:14px;font-weight:600}
.tsbi{width:100%;border-collapse:collapse;margin:12px 0 10px;font-size:12.5px}.tsbi th{background:#eef2f8;color:#13263f;text-align:right;width:15%;padding:6px 8px;border:1px solid #cfd8e6;font-weight:600}.tsbi td{padding:6px 8px;border:1px solid #cfd8e6;width:35%}.tsbi small{display:block;color:#666;font-size:11px}.tsbl{display:inline-block;min-width:140px}
.tsbd{width:100%;border-collapse:collapse;font-size:11.5px;table-layout:fixed}.tsbd th{background:#13263f;color:#fff;padding:5px 3px;border:1px solid #13263f;font-weight:600;font-size:11px}.tsbd td{border:1px solid #b9c4d6;height:22px;padding:0 4px;text-align:center}.tsbd tr.fri td{background:#f3f5f9}.tsbd tfoot th,.tsbd tfoot td{background:#eef2f8;color:#13263f;height:24px;border:1px solid #b9c4d6}
.tsbd th:nth-child(1){width:9%}.tsbd th:nth-child(2){width:7%}
.tsbn{font-size:11.5px;margin:10px 0;color:#333}.tsbs{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-top:8px}.tsbs div{border-top:1px solid #13263f;padding-top:6px;text-align:center;font-size:12px}.tsbs b{display:block}.tsbs span{color:#666;font-size:11px}
@media print{@page{size:A4 portrait;margin:8mm}.side,.gbar,.fab,.noprint,.preview,.msg{display:none!important}.app,.main,.body{display:block!important;margin:0!important;padding:0!important;max-width:none!important;background:#fff!important}html[data-theme]{--bg:#fff}.tsb{border:0;padding:0;max-width:none}.tsbd td{height:19px}body{background:#fff}}</style>
