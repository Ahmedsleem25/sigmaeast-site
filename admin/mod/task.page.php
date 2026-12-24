<?php
// Directions and follow-up (Ahmed, 24 Dec 2026). Directors (main admin, General Manager, Executive Manager, planning manager) see every task and
// write new ones; everyone else sees only the tasks directed to them.
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/task-lib.php';
$tkMe = sg_me(); $tkDir = tk_director($tkMe) && !sg_previewing(); $tkUsers = sg_users(); $tkMy = $tkMe['id'] ?? '';
$tkAll = array_filter(tk_all(), fn($t) => sg_previewing() ? in_array($tkMy, (array)$t['to'], true) : tk_sees($t, $tkMe));
uasort($tkAll, fn($a, $b) => [$a['st'] === 'done', !tk_late($a, $today), ['urgent' => 0, 'high' => 1, 'normal' => 2][$a['prio']] ?? 2, $a['due'] ?: '9999', $b['at']] <=> [$b['st'] === 'done', !tk_late($b, $today), ['urgent' => 0, 'high' => 1, 'normal' => 2][$b['prio']] ?? 2, $b['due'] ?: '9999', $a['at']]);
$tf = preg_replace('/[^a-z]/', '', $_GET['f'] ?? 'open');
$TF = ['open' => 'المفتوحة', 'late' => 'المتأخرة', 'mine' => 'الموجّهة إليّ', 'sent' => 'التي كتبتها', 'done' => 'المنتهية', 'all' => 'الكل'];
if (!$tkDir) unset($TF['sent']); if (!isset($TF[$tf])) $tf = 'open';
$tIn = fn($k, $t) => match ($k) { 'open' => $t['st'] !== 'done', 'late' => tk_late($t, $today), 'mine' => in_array($tkMy, (array)$t['to'], true), 'sent' => ($t['by'] ?? '') === $tkMy, 'done' => $t['st'] === 'done', default => true };
$tkList = array_filter($tkAll, fn($t) => $tIn($tf, $t)); $tkOne = preg_replace('/[^a-f0-9]/', '', $_GET['t'] ?? '');
$tkOpen = count(array_filter($tkAll, fn($t) => $t['st'] !== 'done')); $tkLate = count(array_filter($tkAll, fn($t) => tk_late($t, $today)));
$tkToday = count(array_filter($tkAll, fn($t) => $t['st'] !== 'done' && ($t['due'] ?? '') === $today)); $tkWeek = count(array_filter($tkAll, fn($t) => $t['st'] === 'done' && substr($t['done_at'] ?? '', 0, 10) >= date('Y-m-d', strtotime('-6 days'))));
$tkAct = array_filter($tkUsers, fn($u) => ($u['status'] ?? '') !== 'suspended');
// a task started from «يحتاج انتباهك اليوم» on the home page: ?p=task&new=1&tt=…&tl=…
if (($tkOne = preg_replace('/[^a-f0-9]/', '', $_GET['t'] ?? '')) !== '' && !sg_previewing()) nt_read($tkMy, '', $tkOne); // opening a task reads its notices
$pre = ['to' => array_values(array_filter([preg_replace('/[^a-f0-9]/', '', $_GET['to'] ?? '')])), 'title' => sigma_clean($_GET['tt'] ?? '', 200), 'link' => preg_match('/^\?[A-Za-z0-9=&_:%.#\-]{1,200}$/', (string)($_GET['tl'] ?? '')) ? (string)$_GET['tl'] : '', 'src' => sigma_clean($_GET['ts'] ?? '', 120)];
$tdItems = []; foreach ($todo ?? [] as [$k, $kl, $n, $d, $w, $wc, $u, $b]) $tdItems[] = ['t' => $kl . ': ' . $n . ($d !== '' ? ' · ' . $d : ''), 'l' => $u, 's' => $kl];
$tkForm = function ($t) use ($hid, $tkAct, $pre, $tdItems) {
  $isNew = !$t; $t = $t ?: ['kind' => 'task', 'title' => $pre['title'], 'note' => '', 'prio' => 'normal', 'due' => '', 'to' => $pre['to'], 'link' => $pre['link'], 'src' => $pre['src']];
  ob_start(); ?>
<form method="post" class="tkf"><?= $hid($isNew ? 'tk_add' : 'tk_edit') ?><?= $isNew ? '' : '<input type="hidden" name="tid" value="' . e($t['id']) . '">' ?>
<input type="hidden" name="link" value="<?= e($t['link'] ?? '') ?>"><input type="hidden" name="src" value="<?= e($t['src'] ?? '') ?>">
<div class="form">
<?php if ($isNew && $tdItems): ?> <label class="w2">اختر من «يحتاج انتباهك اليوم»<select data-td><option value="">أكتب المهمة بنفسي</option><?php foreach ($tdItems as $i => $x) echo '<option value="' . $i . '">' . e(mb_substr($x['t'], 0, 120)) . '</option>'; ?></select></label><?php endif; ?>
 <label class="w2">المهمة<input name="title" required maxlength="200" value="<?= e($t['title']) ?>" placeholder="اكتب أي مهمة أو ملحوظة، داخل العمل أو خارجه"></label>
 <label class="w2">التفاصيل<textarea name="note" rows="3" maxlength="2000" placeholder="اختياري"><?= e($t['note']) ?></textarea></label>
 <label>النوع<select name="kind"><?php foreach (TK_KIND as $k => $l) echo '<option value="' . $k . '"' . ($k === $t['kind'] ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label>
 <label>الأولوية<select name="prio"><?php foreach (TK_PRIO as $k => [$l]) echo '<option value="' . $k . '"' . ($k === $t['prio'] ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label>
 <label>موعد التسليم<input type="date" name="due" value="<?= e($t['due']) ?>"></label>
 <fieldset class="w2 tkto"><legend>توجيه إلى <span class="mu">اختر بالإيميل أو رقم الجوال من الصلاحيات، ويمكن اختيار أكثر من شخص</span></legend>
 <?php foreach ($tkAct as $u) echo '<label class="tku"><input type="checkbox" name="to[]" value="' . e($u['id']) . '"' . (in_array($u['id'], (array)$t['to'], true) ? ' checked' : '') . '><span><b>' . e($u['name']) . '</b>' . (tk_title($u) !== '' ? ' <small class="pill plain">' . e(tk_title($u)) . '</small>' : '') . '<small class="en mu">' . e(tk_contact($u)) . '</small></span></label>'; ?></fieldset>
</div>
<p class="acts" style="margin:12px 0 0"><button><?= $isNew ? 'توجيه' : 'حفظ التعديل' ?></button></p>
</form>
<?php return ob_get_clean(); };
?>
<header class="top"><div class="tt"><h1>التوجيهات والمتابعة</h1><p><?= $tkDir ? 'اكتب أي مهمة أو ملحوظة، أو اخترها من «يحتاج انتباهك اليوم»، ووجّهها لشخص أو أكثر من فريق الأدمن، وتابع حالتها حتى تنتهي.' : 'المهام والملحوظات الموجّهة إليك من الإدارة. غيّر حالتها واكتب ردك أو أرفق ملفاً.' ?></p></div><?php if ($tkDir): ?><a class="btn" href="?p=task&new=1#tkadd">+ توجيه جديد</a><?php endif; ?></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(تم|أضيف)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<?php if (!empty($TK_OUT['sent'])): ?><section class="card" style="border-color:var(--brand)"><h2>إشعار الموجّه إليهم</h2><ul class="tkn"><?php foreach ($TK_OUT['sent'] as $s) echo '<li><b>' . e($s['name']) . '</b> · ' . e($s['res']) . ($s['wa'] ? ' <a class="btn wa sm" href="' . e($s['wa']) . '" target="_blank" rel="noopener">إرسال على واتساب</a>' : '') . '</li>'; ?></ul>
<p class="mu" style="margin:6px 0 0;font-size:13px">رسالة واتساب تُفتح جاهزة وترسلها أنت من واتساب الشركة، لأنه لا يوجد مزود واتساب بعد.</p></section><?php endif; ?>
<div class="kpis">
 <a class="kpi" href="?p=task&f=open"><span>مفتوحة</span><b><?= $tkOpen ?></b><small>مهمة وملحوظة</small></a>
 <a class="kpi dg" href="?p=task&f=late"><span>متأخرة</span><b><?= $tkLate ?></b><small>فات موعدها ولم تنتهِ</small></a>
 <a class="kpi wr" href="?p=task&f=open"><span>موعدها اليوم</span><b><?= $tkToday ?></b><small>مهمة</small></a>
 <a class="kpi ok" href="?p=task&f=done"><span>انتهت خلال 7 أيام</span><b><?= $tkWeek ?></b><small>مهمة</small></a>
</div>
<?php if ($tkDir && (isset($_GET['new']) || !$tkAll)): ?><section class="card" id="tkadd"><h2>توجيه جديد</h2><?= $tkForm(null) ?></section><?php endif; ?>
<?php if ($tkDir && $tkAll): $tkB = []; foreach ($tkAll as $t) foreach ((array)$t['to'] as $uid) { $b = &$tkB[$uid]; $b = $b ?? ['o' => 0, 'l' => 0, 'd' => 0]; if ($t['st'] === 'done') $b['d']++; else { $b['o']++; if (tk_late($t, $today)) $b['l']++; } unset($b); } ?>
<section class="card"><h2>متابعة الفريق <span class="mu">المفتوح والمتأخر لكل شخص</span></h2>
<div class="tbl"><table><thead><tr><th>الموظف</th><th>المسمى</th><th>مفتوحة</th><th>متأخرة</th><th>منتهية</th></tr></thead><tbody>
<?php uasort($tkB, fn($a, $b) => [$b['l'], $b['o']] <=> [$a['l'], $a['o']]); foreach ($tkB as $uid => $b) echo '<tr><td><b>' . e($tkUsers[$uid]['name'] ?? 'مستخدم محذوف') . '</b><span class="l2 en">' . e(tk_contact($tkUsers[$uid] ?? [])) . '</span></td><td>' . e(tk_title($tkUsers[$uid] ?? []) ?: '—') . '</td><td class="num">' . $b['o'] . '</td><td class="num">' . ($b['l'] ? '<span class="pill dg">' . $b['l'] . '</span>' : '0') . '</td><td class="num">' . $b['d'] . '</td></tr>'; ?>
</tbody></table></div></section><?php endif; ?>
<section class="card"><h2>المهام</h2>
<div class="bar"><nav class="tabs" aria-label="تصفية المهام"><?php foreach ($TF as $k => $l) echo '<a href="?p=task&f=' . $k . '"' . ($k === $tf ? ' aria-current="page"' : '') . '>' . $l . ' <span class="num">' . count(array_filter($tkAll, fn($t) => $tIn($k, $t))) . '</span></a>'; ?></nav></div>
<?php if (!$tkList): ?><div class="empty"><?= $tkAll ? 'لا توجد مهام في هذا التصنيف.' : ($tkDir ? 'لا توجد توجيهات بعد. اكتب أول مهمة من «توجيه جديد».' : 'لا توجد مهام موجّهة إليك.') ?></div>
<?php else: ?><div class="tkl"><?php foreach ($tkList as $t): $lt = tk_late($t, $today); $mine = in_array($tkMy, (array)$t['to'], true); $canSt = !sg_previewing() && ($mine || $tkDir); $canEd = !sg_previewing() && (($t['by'] ?? '') === $tkMy || sg_is_admin()) && $tkDir; ?>
<details class="tki<?= $lt ? ' lt' : '' ?>" id="t-<?= e($t['id']) ?>"<?= $tkOne === $t['id'] ? ' open' : '' ?>><summary>
 <span class="pill <?= TK_PRIO[$t['prio']][1] ?? 'nt' ?>"><?= TK_PRIO[$t['prio']][0] ?? 'عادي' ?></span>
 <span class="tkt"><b><?= e($t['title']) ?></b><small class="mu"><?= TK_KIND[$t['kind'] ?? 'task'] ?> من <?= e($t['by_name'] ?? '') ?> إلى <?= e(tk_names($t, $tkUsers)) ?></small></span>
 <span class="tkd"><?= ($t['due'] ?? '') !== '' ? ard($t['due']) : '<span class="mu">بدون موعد</span>' ?></span>
 <span class="pill <?= $lt ? 'dg' : (TK_ST[$t['st']][1] ?? '') ?>"><?= $lt ? 'متأخرة ' . (int)round((strtotime($today) - strtotime($t['due'])) / 86400) . ' يوم' : TK_ST[$t['st']][0] ?></span></summary>
 <div class="tkb">
 <?= ($t['note'] ?? '') !== '' ? '<p style="white-space:pre-line;margin:0 0 10px">' . e($t['note']) . '</p>' : '' ?>
 <?= ($t['link'] ?? '') !== '' ? '<p style="margin:0 0 10px"><a class="btn s sm" href="' . e($t['link']) . '">فتح ' . e($t['src'] ?: 'الصفحة') . '</a></p>' : '' ?>
 <?php if ($canSt): ?><form method="post" class="tks"><?= $hid('tk_st') ?><input type="hidden" name="tid" value="<?= e($t['id']) ?>"><span>الحالة</span><?php foreach (TK_ST as $k => [$l, $c]) echo '<button name="st" value="' . $k . '" class="sm ' . ($k === $t['st'] ? '' : 'gh') . '"' . ($k === $t['st'] ? ' aria-pressed="true"' : '') . '>' . $l . '</button>'; ?></form><?php endif; ?>
 <?php if ($t['replies']): ?><ul class="tkr"><?php foreach ($t['replies'] as $r) echo '<li><b>' . e($r['by']) . '</b> <small class="mu num">' . e(date('Y-m-d H:i', strtotime($r['at']))) . '</small>' . ($r['text'] !== '' ? '<p>' . nl2br(e($r['text'])) . '</p>' : '') . (!empty($r['file']) ? '<a href="?file=tk&amp;t=' . e($t['id']) . '&amp;n=' . e($r['file']['n']) . '" target="_blank" rel="noopener">' . e($r['file']['o']) . '</a>' : '') . '</li>'; ?></ul><?php endif; ?>
 <?php if ($canSt): ?><form method="post" enctype="multipart/form-data" class="form tkrf"><?= $hid('tk_reply') ?><input type="hidden" name="tid" value="<?= e($t['id']) ?>">
  <label class="w2">رد<textarea name="text" rows="2" maxlength="2000" placeholder="ما تم، أو ما تحتاجه لإنهاء المهمة"></textarea></label>
  <label>ملف (اختياري)<input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx"></label><p class="acts" style="align-self:end;margin:0"><button class="s sm">إضافة الرد</button></p></form><?php endif; ?>
 <details class="tkh"><summary class="mu">سجل المهمة</summary><ul><?php foreach (array_reverse($t['hist'] ?? []) as $h) echo '<li><small class="num mu">' . e(date('Y-m-d H:i', strtotime($h['at']))) . '</small> ' . e($h['by']) . ': ' . e($h['what']) . '</li>'; ?></ul></details>
 <?php if ($canEd): ?><details class="tkh"><summary class="btn gh sm">تعديل أو حذف</summary><?= $tkForm($t) ?>
  <form method="post" style="margin-top:10px"><?= $hid('tk_del') ?><input type="hidden" name="tid" value="<?= e($t['id']) ?>"><button class="dg sm">حذف المهمة</button></form></details><?php endif; ?>
 </div></details>
<?php endforeach; ?></div><?php endif; ?></section>
</main>
<style>.tkl{display:flex;flex-direction:column;gap:8px}.tki{border:1px solid var(--ln);border-radius:12px;background:var(--card,#fff)}.tki.lt{border-color:var(--dg)}.tki>summary{display:grid;grid-template-columns:auto 1fr auto auto;gap:12px;align-items:center;padding:12px 14px;cursor:pointer;list-style:none}.tki>summary::-webkit-details-marker{display:none}
.tkt{display:flex;flex-direction:column;gap:2px;min-width:0}.tkt b{overflow-wrap:anywhere}.tkd{font-size:13px;white-space:nowrap}.tkb{padding:0 14px 14px;border-top:1px solid var(--ln);padding-top:12px}.tks{display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin:0 0 10px}.tks span{font-size:13px;color:var(--mu)}
.tkr{list-style:none;margin:0 0 10px;padding:0;display:flex;flex-direction:column;gap:8px}.tkr li{background:var(--bg2,#f6f3ee);border-radius:10px;padding:8px 10px}.tkr p{margin:4px 0 0}.tkh{margin:8px 0 0}.tkh ul{margin:6px 0 0;padding-inline-start:18px;font-size:13px}
.form .tkto{grid-column:1/-1;min-width:0;margin:0;border:1px solid var(--ln);border-radius:10px;padding:10px 12px;display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:8px 14px}.tkto legend{font-weight:600;padding:0 6px}.tkto legend .mu{font-weight:400;font-size:13px}.form .tku{display:flex;flex-direction:row;gap:8px;align-items:flex-start;font-weight:400;margin:0}.form .tku input{width:18px;height:18px;min-height:0;flex:none;margin-top:3px;padding:0}.tku span{display:flex;flex-direction:column;gap:2px}.tkn{margin:0;padding-inline-start:18px}
[data-ttx][hidden]{display:none}@media (max-width:640px){.tki>summary{grid-template-columns:auto 1fr}.tkd,.tki>summary>.pill:last-child{grid-column:2}}</style>
<script>{const I=<?= json_encode($tdItems, JSON_UNESCAPED_UNICODE) ?>;document.querySelectorAll('[data-td]').forEach(s=>s.addEventListener('change',()=>{const f=s.closest('form'),x=I[s.value];if(!x)return;const E=f.elements;E['title'].value=x.t;E['link'].value=x.l;E['src'].value=x.s;E['title'].focus()}))}</script>
