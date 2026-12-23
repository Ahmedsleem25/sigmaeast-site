<?php
if (!defined('SIGMA_DATA')) exit;
$SG_EXTRA_ACTS += ['q_issue' => ['req', 'edit'], 'q_change' => ['req', 'edit'], 'q_book' => ['eq', 'edit'], 'q_mail' => ['req', 'edit'], 'q_email' => ['req', 'edit'], 'c_mail' => ['ctr', 'edit'], 'c_inv' => ['admin'], 'c_pay' => ['admin'], 'c_reopen' => ['admin'], 'c_portal' => ['ctr', 'edit'],
  'c_issue' => ['ctr', 'add'], 'c_review' => ['ctr', 'approve'], 'c_void' => ['ctr', 'delete'], 'c_end' => ['ctr', 'delete'], 'c_held' => ['ctr', 'delete'], 'c_hand' => ['ctr', 'edit'], 'c_hand_sign' => ['ctr', 'edit'],
  'st_save' => ['admin'], 'st_smtp' => ['admin'], 'st_mailtest' => ['admin'], 'st_img' => ['admin'], 'st_img_del' => ['admin']];
