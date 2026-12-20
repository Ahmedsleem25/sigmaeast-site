<?php
if (!defined('SIGMA_DATA')) exit;
$SG_EXTRA_ACTS += ['inv_make' => ['inv', 'add'], 'inv_edit' => ['inv', 'edit'], 'inv_issue' => ['inv', 'approve'], 'inv_pay' => ['inv', 'edit'],
  'inv_refund' => ['inv', 'approve'], 'inv_void' => ['inv', 'delete'], 'inv_fix' => ['admin']];
