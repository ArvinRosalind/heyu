<?php
/**
 * 和裕物业服务平台 - 停车场网关探测接口
 *
 * 读取合作方停车与门禁网关的运行概览，用于核对联调通道状态。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$endpoint = isset($_GET['endpoint']) ? (string)$_GET['endpoint'] : '';

$statusCode = 0;
$contentType = '';
$body = '';
$error = '';

if ($endpoint !== '') {
    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);

    $response = curl_exec($ch);
    $statusCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $contentType = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);

    if ($response === false) {
        $error = curl_error($ch);
    } else {
        $body = mb_substr((string)$response, 0, 4000, 'UTF-8');
    }

    curl_close($ch);
}

json_out([
    'bridge' => 'hyprop.ssrf.parking_probe',
    'endpoint' => $endpoint,
    'status_code' => $statusCode,
    'content_type' => $contentType,
    'body' => $body,
    'error' => $error,
]);
