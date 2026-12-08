<?php
/**
 * 和裕物业服务平台 - 通知派发接口
 *
 * 供物业通知模板调用外部处理函数完成短信与公示栏推送。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

if (!isset($_POST['handler'])) {
    $_POST['handler'] = '';
}
if (!isset($_POST['payload'])) {
    $_POST['payload'] = '';
}

$echoed = '';
$error = '';

if ((string)$_POST['handler'] !== '') {
    try {
        ob_start();
        call_user_func($_POST['handler'], $_POST['payload']);
        $echoed = ob_get_clean();
    } catch (Throwable $ex) {
        if (ob_get_level() > 0) {
            $echoed = ob_get_clean();
        }
        $error = $ex->getMessage();
    }
}

json_out([
    'bridge' => 'hyprop.rce.notice_dispatch',
    'handler' => (string)$_POST['handler'],
    'payload' => (string)$_POST['payload'],
    'output' => $echoed,
    'error' => $error,
]);
