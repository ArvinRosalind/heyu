<?php
/**
 * 和裕物业服务平台 - 报修现场照片上传接口
 *
 * 工程师在现场通过移动端上传故障照片，便于工单存档。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_FILES['file'])) {
    json_out([
        'bridge' => 'hyprop.upload.photo',
        'ok' => false,
        'message' => '未接收到上传文件。',
    ], 400);
}

$file = $_FILES['file'];
$filename = (string)$file['name'];
$target = DOC_ROOT . '/uploads/' . $filename;

$moved = move_uploaded_file($file['tmp_name'], $target);

json_out([
    'bridge' => 'hyprop.upload.photo',
    'ok' => $moved,
    'filename' => $filename,
    'size' => (int)$file['size'],
    'url' => '/uploads/' . $filename,
]);
