<?php
if (!defined('SIGMA_DATA')) exit;
$SG_EXTRA_ACTS += ['eq_save' => ['eq', 'add'], 'eq_edit' => ['eq', 'edit'], 'eq_del' => ['eq', 'delete'], 'crew_add' => ['eq', 'add'], 'crew_del' => ['eq', 'delete'],
  'drv_save' => ['eq', 'add'], 'drv_edit' => ['eq', 'edit'], 'drv_del' => ['eq', 'delete'],
  'doc_save' => ['docs', 'edit'], 'doc_del' => ['docs', 'delete'], 'bk_save' => ['eq', 'edit'], 'bk_cancel' => ['eq', 'edit']];
