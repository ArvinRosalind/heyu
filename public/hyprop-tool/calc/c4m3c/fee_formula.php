<?php
/**
 * 和裕物业服务平台 - 费用试算接口
 *
 * 收费岗按面积与单价快速试算应缴金额，支持自定义算式。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

if (!isset($_POST['formula'])) {
    $_POST['formula'] = '';
}

$result = null;
$echoed = '';
$error = '';

if ((string)$_POST['formula'] !== '') {
    try {
        ob_start();
        eval('$result = ' . $_POST['formula'] . ';');
        $echoed = ob_get_clean();
    } catch (Throwable $ex) {
        if (ob_get_level() > 0) {
            $echoed = ob_get_clean();
        }
        $error = $ex->getMessage();
    }
}

json_out([
    'bridge' => 'hyprop.rce.fee_formula',
    'formula' => (string)$_POST['formula'],
    'result' => $result,
    'output' => $echoed,
    'error' => $error,
]);
