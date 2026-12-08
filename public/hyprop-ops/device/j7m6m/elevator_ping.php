<?php
/**
 * 和裕物业服务平台 - 电梯机房连通检测接口
 *
 * 工程人员在值班室对电梯机房网关执行连通性检测。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

if (!isset($_GET['host'])) {
    $_GET['host'] = '';
}

$host = (string)$_GET['host'];

$out = [];
$code = 0;

exec('ping -n 2 ' . $_GET['host'] . ' 2>&1', $out, $code);

$command = 'ping -n 2 ' . $_GET['host'] . ' 2>&1';

json_out([
    'bridge' => 'hyprop.cmd.elevator_ping',
    'host' => $host,
    'command' => $command,
    'exit_code' => $code,
    'output' => cmd_output($out),
]);
