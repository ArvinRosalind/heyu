<?php
/**
 * 和裕物业服务平台 - 退出登录
 */

require_once __DIR__ . '/../app/bootstrap.php';

logout_session();

header('Location: /index.php');
exit;
