<?php
// «إشعاراتي»: the signed-in user's own notifications, newest first (Ahmed, 24 Dec 2026)
if (!defined('SIGMA_DATA')) exit;
require_once __DIR__ . '/../../api/task-lib.php';
$ntAll = nt_mine(sg_me()['id'] ?? ''); $ntUn = count(array_filter($ntAll, fn($n) => empty($n['read'])));
?>
<header class="top"><div class="tt"><h1>إشعاراتي</h1><p>ما يخصك وحدك: المهام الموجّهة إليك، والردود، وتغيّر الحالة، والتذكير قبل الموعد، والتأخير. ويصلك مثلها على بريدك المسجل.</p></div>
<?php if ($ntUn && !sg_previewing()): ?><form method="post"><?= $hid('nt_read') ?><button class="s">تمت قراءة الكل (<?= $ntUn ?>)</button></form><?php endif; ?></header>
<main class="body">
<?php if ($msg) echo '<p class="msg' . (preg_match('/^تم/u', $msg) ? '' : ' e') . '">' . e($msg) . '</p>'; ?>
<section class="card"><h2>الإشعارات <span class="mu"><?= $ntUn ? $ntUn . ' غير مقروء' : 'كلها مقروءة' ?></span></h2>
<?php if (!$ntAll): ?><div class="empty">لا توجد إشعارات بعد. يظهر هنا كل ما يُوجَّه إليك من مهام وما يتغير فيها.</div>
<?php else: ?><ul class="belll ntp"><?php foreach ($ntAll as $nx) echo '<li' . (empty($nx['read']) ? ' class="un"' : '') . '><a href="?p=task&amp;t=' . e($nx['tid']) . '#t-' . e($nx['tid']) . '"><small>' . e(NT_KIND[$nx['k']] ?? 'إشعار') . ' · ' . ard(date('Y-m-d', strtotime($nx['at']))) . ' · <span class="num" dir="ltr">' . e(date('H:i', strtotime($nx['at']))) . '</span></small><b>' . e($nx['title']) . '</b><span>' . e($nx['line']) . '</span></a></li>'; ?></ul><?php endif; ?></section>
</main>
<style>.ntp{max-height:none;border:1px solid var(--ln);border-radius:12px;overflow:hidden}</style>
