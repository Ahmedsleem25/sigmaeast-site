<?php
if (!defined('SIGMA_DATA')) exit;
// client follow-up: status, payment promises and actions; main admin only, like legal action (final design file, 20 Dec 2026)
$SG_EXTRA_ACTS += ['cfu_st' => ['admin'], 'cfu_act' => ['admin'], 'cfu_pr' => ['admin'], 'cfu_pr_set' => ['admin'], 'cfu_del' => ['admin']];
