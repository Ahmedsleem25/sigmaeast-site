<?php
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/task-lib.php'; // the job titles (Ahmed, 24 Dec 2026)
$users = sg_users(); $editU = $users[preg_replace('/[^a-f0-9]/', '', $_GET['u'] ?? '')] ?? null;
$canAdd = can('usr', 'add') && !sg_previewing(); $canEd = can('usr', 'edit') && !sg_previewing(); $canDel = can('usr', 'delete') && !sg_previewing();
$ST_P = ['invited' => 'wr', 'active' => 'ok', 'suspended' => 'dg'];
$drvList = sigma_json('drivers.json'); $empList = sigma_json('employees.json');
// one form for adding and editing
$uform = function ($u) use ($hid, $drvList, $empList) {
  $isNew = !$u; $u = $u ?: ['name' => '', 'method' => 'email', 'email' => '', 'phone' => '', 'role' => 'site', 'channel' => 'email', 'perms' => []];
  $P = sg_perms_of($u); $ph = $u['phone'] ? '0' . substr($u['phone'], 3) : '';
  ob_start(); ?>
<form method="post" class="uf" data-uf><?= $hid($isNew ? 'usr_add' : 'usr_edit') ?><?php if (!$isNew) echo '<input type="hidden" name="uid" value="' . e($u['id']) . '">'; ?>
<div class="form">
 <label class="w2">الاسم<input name="name" value="<?= e($u['name']) ?>" required maxlength="80"></label>
 <div class="w2"><span style="display:block;font-weight:600;margin-bottom:6px">طريقة الإضافة والدخول</span>
  <div class="seg" role="radiogroup"><label><input type="radio" name="method" value="phone"<?= $u['method'] === 'phone' ? ' checked' : '' ?>>برقم الجوال</label><label><input type="radio" name="method" value="email"<?= $u['method'] !== 'phone' ? ' checked' : '' ?>>بالإيميل</label></div></div>
 <label data-f="phone">رقم الجوال<input name="phone" value="<?= e($ph) ?>" dir="ltr" inputmode="tel" placeholder="05XXXXXXXX" pattern="(05|\+?9665|5)[0-9]{8}" title="رقم جوال سعودي يبدأ بـ 05"></label>
 <label data-f="email">إيميل سجما<input name="email" type="email" value="<?= e($u['email']) ?>" dir="ltr" placeholder="name@<?= e(SIGMA_MAIL_DOMAIN) ?>" pattern="[A-Za-z0-9._%+\-]+@<?= e(preg_quote(SIGMA_MAIL_DOMAIN)) ?>" title="إيميل على نطاق <?= e(SIGMA_MAIL_DOMAIN) ?> فقط"></label>
 <label>المسمى الوظيفي<select name="title" data-tt><option value="">بدون مسمى</option><?php foreach (TK_TITLES as $k => $l) echo '<option value="' . $k . '"' . (($u['title'] ?? '') === $k ? ' selected' : '') . '>' . $l . '</option>'; ?><option value="x"<?= ($u['title'] ?? '') === 'x' ? ' selected' : '' ?>>مسمى آخر</option></select></label>
 <label data-ttx<?= ($u['title'] ?? '') === 'x' ? '' : ' hidden style="display:none"' ?>>اكتب المسمى<input name="title_x" maxlength="60" value="<?= e($u['title_x'] ?? '') ?>"></label>
 <label>الدور<select name="role"><?php foreach (SG_ROLES as $k => $l) if ($k !== 'admin' || sg_is_admin()) echo '<option value="' . $k . '"' . ($k === $u['role'] ? ' selected' : '') . '>' . $l . '</option>'; ?></select></label>
 <label>إرسال الدعوة والتحقق عبر<select name="channel"><option value="whatsapp"<?= ($u['channel'] ?? '') === 'whatsapp' ? ' selected' : '' ?>>واتساب على الجوال المسجل</option><option value="email"<?= ($u['channel'] ?? 'email') === 'email' ? ' selected' : '' ?>>الإيميل المسجل</option></select></label>
 <?php if ($drvList): ?><label>ربط بسائق (لدور السائق)<select name="drv"><option value="">بدون</option><?php foreach ($drvList as $d) echo '<option value="' . e($d['id']) . '"' . (($u['drv'] ?? '') === $d['id'] ? ' selected' : '') . '>' . e($d['code'] . ' · ' . $d['name']) . '</option>'; ?></select></label><?php endif; ?>
 <?php if ($empList): ?><label>ربط بموظف (لدور الموظف)<select name="emp"><option value="">بدون</option><?php foreach ($empList as $d) echo '<option value="' . e($d['id']) . '"' . (($u['emp'] ?? '') === $d['id'] ? ' selected' : '') . '>' . e($d['code'] . ' · ' . $d['name']) . '</option>'; ?></select></label><?php endif; ?>
</div>
<details class="perm-d"<?= $u['role'] === 'custom' ? ' open' : '' ?>><summary>الصلاحيات لكل قسم وإجراء</summary>
<p class="mu" style="margin:8px 0">تتغير تلقائياً حسب الدور. أي تعديل هنا يحوّل الدور إلى «مخصص». الصلاحيات تُفرض من الخادم، لا من الشاشة فقط.</p>
<div class="chk tbl"><table><thead><tr><th>القسم</th><?php foreach (SG_ACTIONS as $a => $al) echo "<th>$al</th>"; ?></tr></thead><tbody>
<?php foreach (SG_SECTIONS as $s => $sl): ?><tr><td><?= e($sl) ?></td><?php foreach (SG_ACTIONS as $a => $al) echo '<td><input type="checkbox" name="perms[' . $s . '][]" value="' . $a . '" aria-label="' . e($sl . ' ' . $al) . '"' . (in_array($a, $P[$s] ?? [], true) ? ' checked' : '') . '></td>'; ?></tr><?php endforeach; ?>
</tbody></table></div></details>
<p class="acts" style="margin:14px 0 0"><button><?= $isNew ? 'إضافة وإرسال الدعوة' : 'حفظ التعديلات' ?></button><?php if (!$isNew) echo ' <a class="btn gh" href="?p=usr">إلغاء</a>'; ?></p>
</form>
<?php return ob_get_clean(); };
$sends = array_reverse(sigma_read('sends.jsonl'));
?>
<header class="top"><div class="tt"><h1>المستخدمون والصلاحيات</h1><p>أضف المشرفين وباقي الفريق برقم الجوال أو بإيميل سجما، وحدد لكل واحد ما يراه وما يعدله.</p></div><?php if ($canAdd && !$editU): ?><a class="btn" href="#add">+ إضافة مستخدم</a><?php endif; ?></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^(حُ|سُ|رُ|أُ|فُ|تم|أضيف|تمت)/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<?php if (!empty($INV_OUT)): ?><section class="card" style="border-color:var(--brand)"><h2>دعوة <?= e($INV_OUT['name']) ?></h2>
<p style="margin:0 0 8px"><?= e($INV_OUT['result']) ?>، إلى <span class="en"><?= e(sg_mask($INV_OUT['to'] ?? '')) ?></span>. الرابط صالح 72 ساعة ولمرة واحدة، والمستخدم يعيّن كلمة مروره بنفسه.</p>
<?php if ($INV_OUT['wa']): ?><p class="acts" style="margin:0 0 8px"><a class="btn wa" href="<?= e($INV_OUT['wa']) ?>" target="_blank" rel="noopener">افتح واتساب برسالة الدعوة للرقم المسجل</a></p><p class="mu" style="margin:0 0 8px">الإرسال الآلي بواتساب يعمل بعد اختيار مزود رسمي (القسم 12). إلى ذلك الحين، أرسلها أنت من واتساب الشركة.</p><?php endif; ?>
<label>رابط الدعوة (لا ترسله لغير صاحبه)<input readonly value="<?= e($INV_OUT['link']) ?>" dir="ltr" onclick="this.select()"></label></section><?php endif; ?>

<?php if ($editU && $canEd): ?><section class="card"><h2>تعديل <?= e($editU['name']) ?></h2><?= $uform($editU) ?></section><?php endif; ?>

<section class="card"><h2>المستخدمون <span class="mu num"><?= count($users) ?></span></h2>
<div class="tbl"><table><thead><tr><th>المستخدم</th><th>الدخول (جوال / إيميل)</th><th>الدور والمسمى</th><th>الحالة</th><th></th></tr></thead><tbody>
<?php foreach ($users as $u): $me = $u['id'] === (sg_me()['id'] ?? ''); ?>
<tr><td><b><?= e($u['name']) ?></b><?= $me ? ' <span class="pill plain">أنت</span>' : '' ?><span class="l2">أُضيف <?= ard(substr($u['created'] ?? '', 0, 10)) ?><?= !empty($u['by']) ? ' · بواسطة ' . e($u['by']) : '' ?></span></td>
<td><?= $u['method'] === 'phone' ? 'جوال' : 'إيميل' ?><span class="l2 en"><?= e($u['method'] === 'phone' ? $u['phone'] : $u['email']) ?></span></td>
<td><?= e(SG_ROLES[$u['role']] ?? $u['role']) ?><?= tk_title($u) !== '' ? '<span class="l2">' . e(tk_title($u)) . '</span>' : '' ?></td>
<td><span class="pill <?= $ST_P[$u['status']] ?? '' ?>"><?= e(SG_ST[$u['status']] ?? $u['status']) ?></span><?php if (!empty($u['inv']['exp']) && $u['inv']['exp'] < time()) echo '<span class="l2">الدعوة انتهت</span>'; ?></td>
<td class="act">
<?php if ($canEd): ?><a class="btn sm s" href="?p=usr&u=<?= e($u['id']) ?>">تعديل</a>
<form method="post"><?= $hid('usr_invite') ?><input type="hidden" name="uid" value="<?= e($u['id']) ?>"><button class="gh sm"><?= $u['status'] === 'invited' ? 'إعادة الدعوة' : 'رابط كلمة مرور' ?></button></form>
<?php if (!$me): ?><form method="post"><?= $hid($u['status'] === 'suspended' ? 'usr_resume' : 'usr_suspend') ?><input type="hidden" name="uid" value="<?= e($u['id']) ?>"><button class="sm <?= $u['status'] === 'suspended' ? 's' : 'dg' ?>"><?= $u['status'] === 'suspended' ? 'تفعيل' : 'إيقاف فوري' ?></button></form><?php endif; ?>
<?php endif; ?>
<?php if (sg_is_admin() && !$me && $u['status'] === 'active'): ?><form method="post"><?= $hid('as_on') ?><input type="hidden" name="as" value="<?= e($u['id']) ?>"><button class="gh sm" title="اعرض اللوحة كما يراها">معاينة</button></form><?php endif; ?>
<?php if ($canDel && !$me): ?><details style="display:inline-block"><summary class="mu" style="font-size:13px">حذف</summary><form method="post" style="display:flex;gap:6px;margin-top:6px"><?= $hid('usr_del') ?><input type="hidden" name="uid" value="<?= e($u['id']) ?>"><button class="dg sm">حذف</button></form></details><?php endif; ?>
</td></tr>
<?php endforeach; ?>
</tbody></table></div></section>

<?php if ($canAdd && !$editU): ?><section class="card" id="add"><h2>إضافة مستخدم</h2>
<p class="mu" style="margin:0 0 12px">تصل المستخدم دعوة يعيّن منها كلمة مروره بنفسه. لا نرسل كلمات مرور جاهزة، ولا تطلبها من أحد في الشات.</p>
<?= $uform(null) ?></section><?php endif; ?>

<?php if (sg_is_admin()): ?><section class="card"><h2>معاينة اللوحة بدور معيّن</h2>
<p class="mu" style="margin:0 0 10px">اطّلع على ما يراه المستخدم بالضبط قبل إضافته. المعاينة للعرض فقط، والحفظ متوقف فيها.</p>
<form method="post" style="display:flex;gap:8px;flex-wrap:wrap;max-width:560px"><?= $hid('as_on') ?><select name="as" style="flex:1"><?php foreach (SG_ROLES as $k => $l) if (!in_array($k, ['admin', 'custom'], true)) echo '<option value="' . $k . '"' . ($k === 'site' ? ' selected' : '') . '>الدخول كـ ' . $l . '</option>'; ?></select><button class="s">ابدأ المعاينة</button></form></section><?php endif; ?>

<section class="card"><h2>آخر الإرسالات (دعوات ورموز)</h2>
<?php if (!$sends): ?><p class="mu">لا توجد إرسالات بعد.</p><?php else: ?><div class="tbl"><table><thead><tr><th>الوقت</th><th>الغرض</th><th>القناة</th><th>إلى</th><th>النتيجة</th></tr></thead><tbody>
<?php foreach (array_slice($sends, 0, 25) as $x) echo '<tr><td class="num">' . e(date('Y-m-d H:i', strtotime($x['at']))) . '</td><td>' . e($x['purpose']) . '</td><td>' . ($x['channel'] === 'whatsapp' ? 'واتساب' : 'إيميل') . '</td><td class="en">' . e($x['to']) . '</td><td>' . e($x['result']) . '</td></tr>'; ?>
</tbody></table></div><?php endif; ?></section>
</main>
<script>
{const T=<?= json_encode(array_map(fn($r) => sg_role_perms($r), array_combine(array_keys(SG_ROLES), array_keys(SG_ROLES)))) ?>;
document.querySelectorAll('[data-uf]').forEach(f=>{
 const role=f.querySelector('[name=role]'),ch=f.querySelector('[name=channel]'),tt=f.querySelector('[data-tt]'),ttx=f.querySelector('[data-ttx]');
 tt&&tt.addEventListener('change',()=>{const o=tt.value==='x';ttx.hidden=!o;ttx.style.display=o?'':'none'});
 const mark=()=>{const m=f.querySelector('[name=method]:checked').value;f.querySelectorAll('[data-f]').forEach(l=>{const on=l.dataset.f==m;l.classList.toggle('field-on',on);l.querySelector('input').required=on});};
 f.querySelectorAll('[name=method]').forEach(r=>r.addEventListener('change',()=>{mark();ch.value=f.querySelector('[name=method]:checked').value=='phone'?'whatsapp':'email'}));mark();
 const fill=()=>{if(role.value=='custom')return;const p=T[role.value]||{};f.querySelectorAll('.chk input').forEach(i=>{const s=i.name.slice(6,i.name.indexOf(']'));i.checked=(p[s]||[]).includes(i.value)})};
 role.addEventListener('change',fill);
 f.querySelectorAll('.chk input').forEach(i=>i.addEventListener('change',()=>{role.value='custom'}));
});}
</script>
