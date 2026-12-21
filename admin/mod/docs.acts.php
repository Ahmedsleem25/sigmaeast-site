<?php
if (!defined('SIGMA_DATA')) exit;
$SG_EXTRA_ACTS += ['q_issue' => ['req', 'edit'], 'q_change' => ['req', 'edit'], 'q_book' => ['eq', 'edit'],
  'c_issue' => ['ctr', 'add'], 'c_review' => ['ctr', 'approve'], 'c_void' => ['ctr', 'delete'], 'c_end' => ['ctr', 'delete'], 'c_held' => ['ctr', 'delete'], 'c_hand' => ['ctr', 'edit'], 'c_hand_sign' => ['ctr', 'edit'],
  'st_save' => ['admin'], 'st_img' => ['admin'], 'st_img_del' => ['admin']];
