<?php
if (!defined('SIGMA_DATA')) exit;
// accounts and custody: main admin only (Ahmed, 20 Dec 2026)
$SG_EXTRA_ACTS += ['led_mv_save' => ['admin'], 'led_mv_del' => ['admin'], 'led_acc_save' => ['admin'], 'led_acc_del' => ['admin']];
