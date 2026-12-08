<?php
/**
 * 和裕物业服务平台 - 房屋检索接口
 *
 * 供客服在接待页按房号快速查询业主与房屋信息。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$code = isset($_GET['code']) ? (string)$_GET['code'] : '';

$sql = "SELECT room_no, owner_name FROM rooms WHERE room_no = '" . $code . "'";

$rows = [];
$error = '';

try {
    $result = $pdo->query($sql);
    foreach ($result as $row) {
        $rows[] = [
            'room_no' => $row['room_no'],
            'owner_name' => $row['owner_name'],
        ];
    }
} catch (PDOException $ex) {
    $error = $ex->getMessage();
}

json_out([
    'bridge' => 'hyprop.sqli.room_search',
    'code' => $code,
    'count' => count($rows),
    'rows' => $rows,
    'error' => $error,
]);
