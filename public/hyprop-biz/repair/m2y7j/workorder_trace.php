<?php
/**
 * 和裕物业服务平台 - 工单流转查询接口
 *
 * 按工单号返回受理状态与处理人，供前台跟进进度。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$orderNo = isset($_GET['order_no']) ? (string)$_GET['order_no'] : '';

$sql = "SELECT order_no, status FROM work_orders WHERE order_no = '" . $orderNo . "'";

$rows = [];
$error = '';

try {
    $result = $pdo->query($sql);
    foreach ($result as $row) {
        $rows[] = [
            'order_no' => $row['order_no'],
            'status' => $row['status'],
        ];
    }
} catch (PDOException $ex) {
    $error = $ex->getMessage();
}

json_out([
    'bridge' => 'hyprop.sqli.workorder_trace',
    'order_no' => $orderNo,
    'count' => count($rows),
    'rows' => $rows,
    'error' => $error,
]);
