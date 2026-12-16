<?php
// Employees: fixed EMP-NN code, personal link and QR, internal request form, follow-ups, conversion, and a monthly commission statement.
// The commission rate is a placeholder until Ahmed decides it; with no rate the statement shows the base only.
if (!defined('SIGMA_DATA')) exit;
$users = sg_users(); $me = sg_me(); $ro = sg_previewing(); $isAdmin = sg_is_admin();
$seeAll = $isAdmin || can('emp', 'edit') || can('emp', 'approve');
$rate = crm_comm_rate(); $cs = sigma_json('commission.json');
$allReq = crm_all_requests(); $quotes = sigma_json('quotes.json'); $today = date('Y-m-d');
$mon = preg_match('/^\d{4}-\d{2}$/', $_GET['m'] ?? '') ? $_GET['m'] : date('Y-m');
$st = fn($r) => crm_req_status($r['id']);
$open = fn($r) => !in_array($st($r), CRM_CLOSED, true);
$staff = array_filter($users, fn($u) => ($u['role'] ?? '') === 'employee' || !empty($u['emp']));
// commission lines of one employee for a month: each instalment paid in that month, on a quote of a request he owns
$stmt = function ($uid) use ($allReq, $quotes, $mon, $rate, $st) {
  $o = [];
  foreach ($allReq as $r) {
    if (($r['owner'] ?? '') !== $uid || $st($r) === 'ملغي' || empty($quotes[$r['id']])) continue;
    $q = $quotes[$r['id']]; $base = crm_comm_base($q);
    foreach ($q['inst'] ?? [] as $i) if (!empty($i['paid']) && substr($i['paid'], 0, 7) === $mon) {
      $pct = (float)($i[1] ?? 0); $part = round($base * $pct / 100, 2);
      $o[] = ['no' => $r['no'] ?? $r['id'], 'id' => $r['id'], 'name' => $r['name'] ?? '', 'label' => $i[0] ?? '', 'paid' => $i['paid'], 'pct' => $pct, 'base' => $base, 'part' => $part, 'comm' => $rate === null ? null : round($part * $rate / 100, 2)];
    }
  }
  return $o;
};
$stats = function ($uid) use ($allReq, $st, $open, $today, $quotes) {
  $mine = array_filter($allReq, fn($r) => ($r['owner'] ?? '') === $uid);
  $won = count(array_filter($mine, fn($r) => in_array($st($r), ['مؤكد', 'مكتمل'], true)));
  return ['n' => count($mine), 'open' => count(array_filter($mine, $open)), 'quoted' => count(array_filter($mine, fn($r) => isset($quotes[$r['id']]))), 'won' => $won,
    'conv' => count($mine) ? round($won / count($mine) * 100) : 0, 'due' => count(array_filter($mine, fn($r) => $open($r) && !empty($r['fu']) && $r['fu'] <= $today))];
};
$stTable = function ($lines) use ($rate) { if (!$lines) return '<p class="mu">لا توجد دفعات محصلة في هذا الشهر على طلباتك.</p>'; ob_start(); $tb = 0; $tc = 0; ?>
<div class="tbl"><table><thead><tr><th>الطلب</th><th>الدفعة</th><th>تاريخ التحصيل</th><th>صافي الإيجار</th><th>نسبة الدفعة</th><th>الأساس المحصل</th><th>العمولة</th></tr></thead><tbody>
<?php foreach ($lines as $l): $tb += $l['part']; $tc += $l['comm'] ?? 0; ?><tr><td><a class="num" href="?q=<?= e($l['id']) ?>"><?= e($l['no']) ?></a><span class="l2"><?= e($l['name']) ?></span></td><td><?= e($l['label']) ?></td><td><?= ard($l['paid']) ?></td><td class="num"><?= number_format($l['base'], 2) ?></td><td class="num"><?= qs_num($l['pct']) ?>%</td><td class="num"><?= number_format($l['part'], 2) ?></td><td class="num"><?= $l['comm'] === null ? '<span class="mu">تنتظر النسبة</span>' : number_format($l['comm'], 2) ?></td></tr>
<?php endforeach; ?><tr><td colspan="5"><b>الإجمالي</b></td><td class="num"><b><?= number_format($tb, 2) ?></b></td><td class="num"><b><?= $rate === null ? '—' : number_format($tc, 2) ?></b></td></tr></tbody></table></div>
<?php return ob_get_clean(); };
$monNav = '<form method="get" style="display:flex;gap:8px;align-items:center"><input type="hidden" name="p" value="emp"><input type="month" name="m" value="' . e($mon) . '"><button class="s sm">عرض</button></form>';
$empLast = $GLOBALS['empLast'] ?? null;
?>
<header class="top"><div class="tt"><h1>الموظفون والعمولة</h1><p>كل موظف له كود ثابت ورابط خاص. الطلب يُسجل باسم أول موظف سجّله، والعمولة تُحسب من صافي الإيجار المحصل فقط.</p></div></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<?php if ($empLast && ($wa = sigma_phone_wa($empLast['phone'] ?? ''))): $txt = 'السلام عليكم ' . $empLast['name'] . '، استلمنا طلبكم رقم ' . $empLast['no'] . ' لدى سجما للمقاولات، وسنرسل لكم عرض السعر بعد مراجعته.'; ?>
<p class="note">لن يُرسل شيء تلقائياً. إذا أردت تأكيد الاستلام للعميل، اضغط: <a class="btn s sm" target="_blank" rel="noopener" href="https://wa.me/<?= e($wa) ?>?text=<?= rawurlencode($txt) ?>">فتح واتساب برسالة التأكيد</a></p><?php endif; ?>

<?php if (!empty($me['emp']) || ($me['role'] ?? '') === 'employee'): $my = $stats($me['id']); ?>
<section class="card"><h2>رابطي وكودي</h2>
<?php if (empty($me['emp'])): ?><p class="mu">لم يُنشأ لك كود بعد. اطلب من الأدمن الرئيسي إنشاءه من هذه الصفحة.</p>
<?php else: $link = crm_emp_link($me['emp']); ?>
<div style="display:flex;gap:24px;flex-wrap:wrap;align-items:center"><div data-qr="<?= e($link) ?>" style="background:#fff;padding:8px;border-radius:12px"></div>
<div><p style="margin:0 0 6px">الكود: <b class="num"><?= e($me['emp']) ?></b></p><p style="margin:0 0 10px"><input readonly dir="ltr" value="<?= e($link) ?>" onclick="this.select()" style="min-width:320px"></p>
<p class="mu" style="margin:0;font-size:13px">أي طلب يصل من هذا الرابط يُسجل باسمك، إلا إذا كان لنفس العميل طلب نشط أو كان مسجلاً باسم موظف آخر قبلك.</p></div></div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script><script>document.querySelectorAll('[data-qr]').forEach(function(d){new QRCode(d,{text:d.dataset.qr,width:160,height:160});});</script>
<?php endif; ?>
<dl class="facts" style="margin-top:14px"><div><dt>طلباتي</dt><dd class="num"><?= $my['n'] ?></dd></div><div><dt>مفتوحة</dt><dd class="num"><?= $my['open'] ?></dd></div><div><dt>نسبة التحويل</dt><dd class="num"><?= $my['conv'] ?>%<small><?= $my['won'] ?> مؤكد أو مكتمل</small></dd></div><div><dt>متابعات مستحقة</dt><dd class="num"><?= $my['due'] ?></dd></div></dl></section>

<?php if (can('req', 'add') && !$ro): ?><section class="card" id="ereq"><h2>تسجيل طلب عميل</h2>
<form method="post"><?= $hid('emp_req') ?><div class="form">
 <label>مصدر الطلب<select name="src"><?php foreach (CRM_SRC as $k => $l) echo '<option value="' . $k . '">' . $l . '</option>'; ?></select></label>
 <label>اسم الشركة أو العميل<input name="name" required maxlength="120"></label>
 <label>جوال العميل<input name="phone" required dir="ltr" inputmode="tel" placeholder="05XXXXXXXX"></label>
 <label>الرقم الموحد (إن وُجد)<input name="unified" dir="ltr" inputmode="numeric" maxlength="10"></label>
 <label>المعدة<select name="eqId"><?php foreach (SIGMA_EQ as $k => $l) echo '<option value="' . e($k) . '">' . e($l) . '</option>'; ?><option value="crew"><?= e(SIGMA_CREW_LABEL) ?></option><option value="">أخرى</option></select></label>
 <label>العدد<input name="qty" type="number" min="1" max="50" value="1"></label>
 <label>المدة<input name="dn" type="number" min="1" max="999" value="1"></label>
 <label>الوحدة<select name="du"><?php foreach (SIGMA_UNITS as $k => $l) echo '<option value="' . $k . '"' . ($k === 'month' ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label>
 <label>المدينة<input name="city" required maxlength="120"></label>
 <label>موقع العمل<input name="site" maxlength="200"></label>
 <label>تاريخ البدء<input name="start" type="date"></label>
 <label>التشغيل<select name="op"><option value="with">مع مشغّل</option><option value="without">بدون مشغّل</option></select></label>
 <label>موعد المتابعة<input name="fu" type="date"></label>
 <label class="w2">ملاحظة العميل<input name="note" maxlength="400"></label>
 <label class="w2">ملاحظة داخلية (لا يراها العميل)<input name="inote" maxlength="400"></label>
</div><p class="acts" style="margin:12px 0 0"><button>تسجيل الطلب باسمي</button><small class="mu">يرفض النظام الطلب إذا كان لنفس العميل طلب نشط، ويذكر لك باسم من.</small></p></form></section><?php endif; ?>

<?php $mineL = array_reverse(array_values(array_filter($allReq, fn($r) => ($r['owner'] ?? '') === $me['id']))); ?>
<section class="card"><h2>طلباتي <span class="mu"><?= count($mineL) ?></span></h2><?php if (!$mineL) echo '<p class="mu">لا توجد طلبات باسمك بعد.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>الطلب</th><th>العميل</th><th>الحالة</th><th>المتابعة</th></tr></thead><tbody>
<?php foreach (array_slice($mineL, 0, 50) as $r): ?><tr><td><a class="num" href="?q=<?= e($r['id']) ?>"><?= e($r['no'] ?? $r['id']) ?></a><span class="l2"><?= e($r['equipment'] ?? '') ?></span></td><td><?= e($r['name'] ?? '') ?></td><td><span class="pill"><?= e($st($r)) ?></span></td><td><?= !empty($r['fu']) ? '<span class="pill ' . ($r['fu'] < $today ? 'dg' : ($r['fu'] === $today ? 'wr' : 'pr')) . '">' . strip_tags(ard($r['fu'])) . '</span>' : '<span class="mu">—</span>' ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php } ?></section>
<section class="card"><h2>كشف عمولتي <span class="mu"><?= e($mon) ?></span></h2><div class="bar" style="margin:0 0 12px"><?= $monNav ?></div><?= $stTable($stmt($me['id'])) ?></section>
<?php endif; ?>

<?php if ($seeAll): ?>
<section class="card"><h2>نسبة العمولة <span class="pill <?= $rate === null ? 'wr' : 'ok' ?>"><?= $rate === null ? 'تنتظر قرارك' : qs_num($rate) . '%' ?></span></h2>
<p class="mu" style="margin:0 0 12px">الأساس: صافي إيجار المعدات والمشغّلين والملحقات بعد الخصم، بدون الضريبة والنقل والديزل والبنود التي على المستأجر. تُستحق مع كل دفعة يتم تحصيلها.</p>
<?php if ($isAdmin && !$ro): ?><form method="post" class="form"><?= $hid('emp_rate') ?><label>النسبة %<input name="rate" dir="ltr" inputmode="decimal" placeholder="غير محددة" value="<?= e($cs['rate'] ?? '') ?>"></label>
 <label class="w2">قواعد إضافية (نص للرجوع)<input name="rules" maxlength="600" value="<?= e($cs['rules'] ?? '') ?>" placeholder="مثال: لا عمولة على العملاء الحاليين للشركة"></label><div class="acts" style="align-self:end"><button class="s">حفظ</button></div></form><?php elseif (!empty($cs['rules'])): ?><p class="note"><?= e($cs['rules']) ?></p><?php endif; ?></section>
<section class="card"><h2>الموظفون <span class="mu"><?= count($staff) ?></span></h2><?php if (!$staff) echo '<p class="mu">لا يوجد مستخدمون بدور موظف بعد. أضفهم من صفحة المستخدمين ثم أنشئ لهم الكود هنا.</p>'; else { ?>
<div class="tbl"><table><thead><tr><th>الموظف</th><th>الكود والرابط</th><th>الطلبات</th><th>مفتوحة</th><th>التحويل</th><th>متابعات مستحقة</th></tr></thead><tbody>
<?php foreach ($staff as $u): $s = $stats($u['id']); ?><tr><td><b><?= e($u['name']) ?></b><span class="l2"><?= e(SG_ROLES[$u['role']] ?? $u['role']) ?><?= ($u['status'] ?? '') !== 'active' ? ' · ' . e(SG_ST[$u['status']] ?? '') : '' ?></span></td>
<td><?php if (!empty($u['emp'])): ?><b class="num"><?= e($u['emp']) ?></b><span class="l2 en"><?= e(crm_emp_link($u['emp'])) ?></span><?php elseif ($isAdmin && !$ro): ?><form method="post"><?= $hid('emp_code') ?><input type="hidden" name="uid" value="<?= e($u['id']) ?>"><button class="s sm">إنشاء كود</button></form><?php else: ?><span class="mu">بدون كود</span><?php endif; ?></td>
<td class="num"><?= $s['n'] ?></td><td class="num"><?= $s['open'] ?></td><td class="num"><?= $s['conv'] ?>%</td><td class="num"><?= $s['due'] ? '<span class="pill wr">' . $s['due'] . '</span>' : '0' ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php } ?></section>
<section class="card"><h2>كشوف العمولة <span class="mu"><?= e($mon) ?></span></h2><div class="bar" style="margin:0 0 12px"><?= $monNav ?></div>
<?php foreach ($staff as $u) { $l = $stmt($u['id']); if (!$l) continue; echo '<h3 class="sub">' . e($u['name']) . (!empty($u['emp']) ? ' <span class="num">' . e($u['emp']) . '</span>' : '') . '</h3>' . $stTable($l); $any = true; }
if (empty($any)) echo '<p class="mu">لا توجد دفعات محصلة على طلبات الموظفين في هذا الشهر.</p>'; ?></section>
<?php endif; ?>
</main>
