<?php
if (!defined('SIGMA_DATA')) exit;
// Qoyod API → accounts, read only on the Qoyod side: main admin only (Ahmed, 20 Dec 2026)
$SG_EXTRA_ACTS += ['qa_key' => ['admin'], 'qa_key_del' => ['admin'], 'qa_check' => ['admin'], 'qa_apply' => ['admin'], 'qa_auto' => ['admin'], 'qa_cus_check' => ['admin'], 'qa_cus_apply' => ['admin']];
