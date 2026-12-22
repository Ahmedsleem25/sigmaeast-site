<?php
if (!defined('SIGMA_DATA')) exit;
// Qoyod upload, hand edits of its documents, and contract numbers for its invoices: main admin only (Ahmed, 16 Dec 2026)
$SG_EXTRA_ACTS += ['qy_import' => ['admin'], 'qy_edit' => ['admin'], 'qc_save' => ['admin'], 'qy_del' => ['admin'], 'qy_pay' => ['admin'], 'qy_pay_many' => ['admin'], 'qy_move' => ['admin'], 'qy_new' => ['admin']];
