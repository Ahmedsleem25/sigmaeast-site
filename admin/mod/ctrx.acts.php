<?php
if (!defined('SIGMA_DATA')) exit;
// editing or deleting a contract (for test contracts and typos): main admin only, checked again in ctrx.run.php (addition of 16 Dec 2026)
$SG_EXTRA_ACTS += ['c_edit' => ['ctr', 'edit'], 'c_del' => ['ctr', 'delete'], 'q_del' => ['req', 'delete']];
