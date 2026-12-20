<?php
if (!defined('SIGMA_DATA')) exit;
// Wafeq → accounts, read only on the Wafeq side: main admin only (Ahmed, 20 Dec 2026)
$SG_EXTRA_ACTS += ['wf_key' => ['admin'], 'wf_key_del' => ['admin'], 'wf_check' => ['admin'], 'wf_apply' => ['admin'], 'wf_auto' => ['admin']];
