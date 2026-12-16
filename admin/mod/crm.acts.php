<?php
if (!defined('SIGMA_DATA')) exit;
// clients, company checks, request owners and follow-ups, employee codes and commission (spec section 7)
$SG_EXTRA_ACTS += [
  'rq_client_new' => ['co', 'add'], 'rq_client_link' => ['co', 'edit'], 'rq_owner' => ['admin'], 'rq_split' => ['admin'], 'rq_follow' => ['req', 'add'],
  'cl_save' => ['co', 'add'], 'cl_del' => ['co', 'delete'], 'cl_wathq' => ['co', 'add'], 'wq_set' => ['admin'],
  'emp_code' => ['admin'], 'emp_rate' => ['admin'], 'emp_req' => ['req', 'add'],
];
