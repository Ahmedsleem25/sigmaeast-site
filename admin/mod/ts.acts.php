<?php
if (!defined('SIGMA_DATA')) exit;
$SG_EXTRA_ACTS += ['ts_add' => ['ts', 'add'], 'ts_copy' => ['ts', 'add'], 'ts_bulk' => ['ts', 'add'], 'ts_edit' => ['ts', 'edit'], 'ts_del' => ['ts', 'delete'],
  'ts_approve' => ['ts', 'approve'], 'ts_unapprove' => ['ts', 'approve'], 'lk_start' => ['ts', 'edit'], 'lk_move' => ['ts', 'edit'], 'lk_end' => ['ts', 'edit']];
