<?php
// On the request page: the company behind the request, who owns it, similar clients and requests, linking to a client, the owner (admin only) and the follow-up.
if (!defined('SIGMA_DATA')) exit;
$cls = crm_clients(); $users = sg_users(); $isAdmin = sg_is_admin();
$linked = !empty($R['client']) && isset($cls[$R['client']]) ? $cls[$R['client']] : null;
$lvl = $linked['level'] ?? ($R['level'] ?? 'new');
$dupes = $linked ? [] : crm_client_dupes($R, $cls);
$hasStrong = (bool)array_filter($dupes, fn($d) => $d['strong']);
$lastReq = function ($c) use ($reqs) { $t = ''; foreach ($reqs as $x) if (in_array($x['id'], $c['reqs'] ?? [], true) || ($x['client'] ?? '') === ($c['id'] ?? '-')) $t = max($t, substr($x['ts'], 0, 10)); return $t; };
$mine = ($R['owner'] ?? '') === (sg_me()['id'] ?? '');
$canFollow = can('req', 'add') && ((sg_me()['role'] ?? '') !== 'employee' || $mine);
$co = array_filter(['الرقم الموحد' => $R['unified'] ?? '', 'السجل التجاري' => $R['cr'] ?? '', 'الرقم الضريبي' => $R['vat'] ?? '', 'العنوان الوطني' => $R['nat'] ?? '']);
?>
<section class="card" id="crm"><h2>العميل والمسؤول عن الطلب <span class="pill <?= CRM_LEVEL_C[$lvl] ?>"><?= CRM_LEVELS[$lvl] ?></span></h2>
<dl class="facts" style="margin:0">
 <div><dt>الشركة كما كتبها العميل</dt><dd><?= e($R['name'] ?: '—') ?><?php foreach ($co as $l => $v) echo '<small>' . $l . ' <span class="num">' . e($v) . '</span></small>'; if (!$co) echo '<small class="mu">لم يكتب أرقام الشركة</small>'; ?></dd></div>
 <div><dt>مسؤول التواصل</dt><dd><?= e(($R['cname'] ?? '') ?: '—') ?><?= !empty($R['crole']) ? '<small>' . e($R['crole']) . '</small>' : '' ?><?= !empty($R['email']) ? '<small class="en">' . e($R['email']) . '</small>' : '' ?></dd></div>
 <div><dt>الموظف المسؤول</dt><dd><?= !empty($R['owner']) ? e(crm_user_name($R['owner'])) : '<span class="mu">بدون موظف</span>' ?><?= !empty($R['owner_by']) ? '<small>' . e($R['owner_by']) . '</small>' : '' ?><?= !empty($R['ref']) ? '<small>وصل من رابط <span class="num">' . e($R['ref']) . '</span></small>' : '' ?><?= !empty($R['src2']) ? '<small>المصدر: ' . e(CRM_SRC[$R['src2']] ?? $R['src2']) . '</small>' : '' ?></dd></div>
 <div><dt>المتابعة</dt><dd><?= !empty($R['fu']) ? '<span class="pill ' . ($R['fu'] < date('Y-m-d') ? 'dg' : ($R['fu'] === date('Y-m-d') ? 'wr' : 'pr')) . '">' . strip_tags(ard($R['fu'])) . '</span>' : '<span class="mu">بدون موعد</span>' ?><?= !empty($R['fnote']) ? '<small>' . e($R['fnote']) . '</small>' : '' ?><?= !empty($R['inote']) ? '<small>ملاحظة داخلية: ' . e($R['inote']) . '</small>' : '' ?></dd></div>
</dl>
<?php if (!empty($R['dup_of'])): ?><p class="msg e" style="margin-top:14px">هذا الطلب يشبه طلباً نشطاً سابقاً<?= $R['dup_of']['no'] ? ' رقم <span class="num">' . e($R['dup_of']['no']) . '</span>' : '' ?> (<?= e(implode('، ', $R['dup_of']['why'] ?? [])) ?>)<?= $R['dup_of']['owner'] ? '، المسجل باسم ' . e(crm_user_name($R['dup_of']['owner'])) : '' ?>. راجعه قبل إعداد عرض سعر جديد.</p><?php endif; ?>
<?php if ($linked): ?>
<p class="note" style="margin-top:14px">مرتبط بالعميل <a href="?p=cl&c=<?= e($linked['id']) ?>"><b><?= e($linked['name']) ?></b></a><?= !empty($linked['owner']) ? ' · مسجل باسم ' . e(crm_user_name($linked['owner'])) : '' ?><?= !empty($linked['verified_at']) ? ' · وُثق ' . strip_tags(ard(substr($linked['verified_at'], 0, 10))) : '' ?></p>
<?php else: ?>
<?php if ($dupes): ?><h3 class="sub">يوجد عميل مشابه</h3><div class="tbl"><table><thead><tr><th>العميل</th><th>سبب التشابه</th><th>مسجل باسم</th><th>آخر طلب</th><th></th></tr></thead><tbody>
<?php foreach ($dupes as $cid => $d): ?><tr><td><b><?= e($d['c']['name']) ?></b><span class="l2"><span class="pill <?= CRM_LEVEL_C[$d['c']['level']] ?? '' ?>"><?= CRM_LEVELS[$d['c']['level']] ?? '' ?></span></span></td><td><?= e(implode('، ', $d['why'])) ?><?= $d['strong'] ? ' <span class="pill dg">نفس الشركة</span>' : '' ?></td>
<td><?= !empty($d['c']['owner']) ? e(crm_user_name($d['c']['owner'])) : '<span class="mu">بدون</span>' ?></td><td><?= ($lr = $lastReq($d['c'])) ? ard($lr) : '<span class="mu">—</span>' ?></td>
<td class="act"><?php if (can('co', 'edit')): ?><form method="post" style="display:inline"><?= $hid('rq_client_link') ?><input type="hidden" name="id" value="<?= e($R['id']) ?>"><input type="hidden" name="cid" value="<?= e($cid) ?>"><button class="sm">ربط الطلب به</button></form><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php if (can('co', 'add')): ?>
<form method="post" class="form" style="margin-top:14px"><?= $hid('rq_client_new') ?><input type="hidden" name="id" value="<?= e($R['id']) ?>">
<?php if ($hasStrong): ?><label class="w2">سبب إنشاء سجل منفصل رغم وجود نفس الشركة<input name="reason" required placeholder="مثال: فرع مستقل بسجل فرعي مختلف"></label><?php endif; ?>
 <div class="acts" style="grid-column:1/-1"><button class="s">إنشاء عميل من بيانات هذا الطلب</button><small class="mu">يبدأ «طلب جديد غير موثق»، والتوثيق من صفحة العملاء بعد قراءة السجل.</small></div></form>
<?php endif; ?>
<?php endif; ?>
<?php if ($isAdmin): ?><h3 class="sub">تغيير الموظف المسؤول</h3>
<form method="post" class="form"><?= $hid('rq_owner') ?><input type="hidden" name="id" value="<?= e($R['id']) ?>">
 <label>الموظف<select name="owner"><option value="">بدون موظف</option><?php foreach ($users as $u) if (($u['status'] ?? '') === 'active') echo '<option value="' . e($u['id']) . '"' . (($R['owner'] ?? '') === $u['id'] ? ' selected' : '') . '>' . e($u['name'] . (!empty($u['emp']) ? ' (' . $u['emp'] . ')' : '')) . '</option>'; ?></select></label>
 <label class="w2">السبب (إلزامي، يُحفظ في السجل)<input name="reason" required minlength="3"></label><div class="acts" style="align-self:end"><button class="s">تغيير</button></div></form>
<?php if (!empty($R['owner_hist'])): ?><ul class="mu" style="margin:8px 0 0;font-size:13px"><?php foreach ($R['owner_hist'] as $h) echo '<li>' . ard(substr($h['at'], 0, 10)) . ' · ' . e(($h['from'] ? crm_user_name($h['from']) : 'بدون') . ' ← ' . ($h['to'] ? crm_user_name($h['to']) : 'بدون') . ' · ' . $h['why'] . ' · ' . $h['by']) . '</li>'; ?></ul><?php endif; ?>
<?php endif; ?>
<?php if ($isAdmin): $qAt = crm_quote_at($R['id']); $spl = $R['split'] ?? []; ?><h3 class="sub">تقسيم العمولة <?= $spl ? '<span class="mu">' . e(implode('، ', array_map(fn($u, $p) => crm_user_name($u) . ' ' . qs_num($p) . '٪', array_keys($spl), $spl))) . '</span>' : '' ?></h3>
<?php if ($qAt !== ''): ?><p class="mu" style="font-size:13px;margin:0">صدر العرض <?= ard(substr($qAt, 0, 10)) ?>، فالتقسيم مقفل.<?= $spl ? '' : ' العمولة كاملة للموظف المسؤول إذا كان مسجلاً قبل العرض.' ?></p>
<?php else: $rows = $spl ?: [($R['owner'] ?? '') => 100, '' => 0]; if (count($rows) < 3) $rows += ['_x' => 0]; ?>
<form method="post" class="form"><?= $hid('rq_split') ?><input type="hidden" name="id" value="<?= e($R['id']) ?>">
<?php $k = 0; foreach ($rows as $u => $p): ?><label>الموظف<select name="su[<?= $k ?>]"><option value="">—</option><?php foreach ($users as $uu) if (($uu['status'] ?? '') === 'active') echo '<option value="' . e($uu['id']) . '"' . ($u === $uu['id'] ? ' selected' : '') . '>' . e($uu['name']) . '</option>'; ?></select></label><label>النسبة %<input name="sp[<?= $k ?>]" inputmode="decimal" dir="ltr" value="<?= $p ? e(qs_num($p)) : '' ?>"></label><?php $k++; endforeach; ?>
<label class="w2">السبب (إلزامي)<input name="reason" required minlength="3"></label><div class="acts" style="align-self:end"><button class="s">حفظ التقسيم</button><small class="mu">المجموع 100٪. اترك الحقول فارغة لإلغاء التقسيم. يُقفل بعد إصدار العرض.</small></div></form><?php endif; endif; ?>
<?php $sh = sigma_status_all()[$R['id']]['hist'] ?? []; if ($sh): ?><h3 class="sub">سجل حالة الطلب</h3><ul class="mu" style="margin:0;font-size:13px"><?php foreach (array_reverse($sh) as $h) echo '<li>' . e(substr($h['at'], 0, 16)) . ' · ' . e(($h['from'] ?? '') . ' ← ' . ($h['to'] ?? '') . ' · ' . ($h['why'] ?? '') . (!empty($h['by']) ? ' · ' . $h['by'] : '')) . '</li>'; ?></ul><?php endif; ?>
<?php if ($canFollow): ?><h3 class="sub">موعد المتابعة</h3>
<form method="post" class="form"><?= $hid('rq_follow') ?><input type="hidden" name="id" value="<?= e($R['id']) ?>">
 <label>تاريخ المتابعة<input type="date" name="fu" value="<?= e($R['fu'] ?? '') ?>"></label><label class="w2">ملاحظة داخلية<input name="fnote" value="<?= e($R['fnote'] ?? '') ?>" placeholder="مثال: ينتظر موافقة المدير المالي"></label><div class="acts" style="align-self:end"><button class="s">حفظ</button></div></form>
<?php endif; ?>
</section>
