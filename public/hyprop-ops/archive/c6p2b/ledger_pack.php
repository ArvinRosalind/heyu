<?php
/**
 * 和裕物业服务平台 - 档案目录打包接口
 *
 * 将指定目录下的档案资料打包为压缩包，供档案岗留存与移交。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

if (!isset($_POST['dir'])) {
    $_POST['dir'] = '';
}

$dir = (string)$_POST['dir'];

// Windows 使用系统自带 bsdtar，避免命令行 tar 无法解析盘符路径
$tarBin = (DIRECTORY_SEPARATOR === '\\' && is_file('C:\\Windows\\System32\\tar.exe'))
    ? 'C:\\Windows\\System32\\tar.exe'
    : 'tar';
$pack = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'hyprop_pack_' . time() . '.tar.gz';

$out = [];
$code = 0;

exec($tarBin . ' -czf ' . $pack . ' -C ' . $_POST['dir'] . ' . 2>&1', $out, $code);

$command = $tarBin . ' -czf ' . $pack . ' -C ' . $_POST['dir'] . ' . 2>&1';

json_out([
    'bridge' => 'hyprop.cmd.ledger_pack',
    'dir' => $dir,
    'archive' => $pack,
    'command' => $command,
    'exit_code' => $code,
    'output' => cmd_output($out),
]);
