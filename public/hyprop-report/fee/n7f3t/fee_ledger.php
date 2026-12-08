<?php
/**
 * 和裕物业服务平台 - 房号费用台账接口
 *
 * 按房号输出该房屋的全部收费单据，供收费岗核对账目。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$roomId = isset($_GET['room_id']) ? (string)$_GET['room_id'] : '';

$sql = "SELECT bill_no, amount FROM fees WHERE room_no = '" . $roomId . "'";

$rows = [];
$error = '';

try {
    $result = $pdo->query($sql);
    foreach ($result as $row) {
        $rows[] = [
            'bill_no' => $row['bill_no'],
            'amount' => $row['amount'],
        ];
    }
} catch (PDOException $ex) {
    $error = $ex->getMessage();
}

json_out([
    'bridge' => 'hyprop.sqli.fee_ledger',
    'room_id' => $roomId,
    'count' => count($rows),
    'rows' => $rows,
    'error' => $error,
]);
