<?php
if (!defined('SIGMA_DATA')) exit;
// directions and follow-up (Ahmed, 24 Dec 2026): every signed-in user may act; who may do what is checked in task.run.php
$SG_EXTRA_ACTS += ['tk_add' => ['any'], 'tk_edit' => ['any'], 'tk_st' => ['any'], 'tk_reply' => ['any'], 'tk_del' => ['any'], 'nt_read' => ['any']];
