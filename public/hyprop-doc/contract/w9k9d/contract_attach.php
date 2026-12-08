<?php
/**
 * 和裕物业服务平台 - 合同附件上传接口
 *
 * 合同岗上传扫描件与补充协议，落盘后登记到合同档案。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_FILES['contract'])) {
    json_out([
        'bridge' => 'hyprop.upload.contract',
        'ok' => false,
        'message' => '未接收到上传文件。',
    ], 400);
}

$file = $_FILES['contract'];
$clientType = (string)($file['type'] ?? '');
$allowed = ['image/jpeg', 'image/png', 'application/pdf'];

if (!in_array($clientType, $allowed, true)) {
    json_out([
        'bridge' => 'hyprop.upload.contract',
        'ok' => false,
        'message' => '仅支持 JPG、PNG 与 PDF 格式的合同附件。',
        'client_type' => $clientType,
    ], 400);
}

$filename = (string)$file['name'];
$target = DOC_ROOT . '/uploads/' . $filename;

$moved = move_uploaded_file($file['tmp_name'], $target);

json_out([
    'bridge' => 'hyprop.upload.contract',
    'ok' => $moved,
    'filename' => $filename,
    'size' => (int)$file['size'],
    'client_type' => $clientType,
    'url' => '/uploads/' . $filename,
]);
