<?php
/**
 * 和裕物业服务平台 - 应用引导文件
 *
 * 职责：会话初始化、路径常量、数据库与鉴权模块加载、通用辅助函数。
 */

declare(strict_types=1);

// 会话安全：Cookie 仅服务端可读
if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '0');
    session_start();
}

define('APP_ROOT', dirname(__DIR__));
define('DOC_ROOT', APP_ROOT . '/public');
define('DB_PATH', APP_ROOT . '/data/hyprop.db');
define('APP_NAME', '和裕物业服务平台');
define('APP_COMPANY', '广东和裕物业管理有限公司');
define('APP_BRAND', 'hyprop');

require_once APP_ROOT . '/app/db.php';
require_once APP_ROOT . '/app/auth.php';

// 全局数据库连接
$pdo = db();

/**
 * 输出 JSON 并结束请求。
 */
function json_out(array $payload, int $status = 200): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/**
 * HTML 输出转义。
 *
 * @param mixed $value
 */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * 金额格式化：千分位 + 两位小数。
 *
 * @param mixed $amount
 */
function money($amount): string
{
    return number_format((float)$amount, 2, '.', ',');
}

/**
 * 面积格式化：保留两位小数。
 *
 * @param mixed $area
 */
function area_text($area): string
{
    return number_format((float)$area, 2, '.', '');
}

/**
 * 日期格式化为中文日期。
 */
function cn_date(?string $date): string
{
    if ($date === null || $date === '') {
        return '—';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return (string)$date;
    }
    return date('Y年m月d日', $ts);
}

/**
 * 读取 GET 参数并转为去空白字符串。
 */
function query_param(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;
    if (is_array($value)) {
        return $default;
    }
    return trim((string)$value);
}

/**
 * 读取 POST 参数并转为去空白字符串。
 */
function post_param(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    if (is_array($value)) {
        return $default;
    }
    return trim((string)$value);
}

/**
 * 取单个标量值（预处理执行）。
 *
 * @param array<string, mixed> $params
 * @return mixed
 */
function db_scalar(PDO $pdo, string $sql, array $params = [])
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

/**
 * 取多行记录（预处理执行）。
 *
 * @param array<string, mixed> $params
 * @return array<int, array<string, mixed>>
 */
function db_rows(PDO $pdo, string $sql, array $params = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * 取单列数组（预处理执行）。
 *
 * @param array<string, mixed> $params
 * @return array<int, mixed>
 */
function db_column(PDO $pdo, string $sql, array $params = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * 收费单未收金额：应收 - 已收 - 减免。
 *
 * @param array<string, mixed> $fee
 */
function fee_outstanding(array $fee): float
{
    $amount = (float)($fee['amount'] ?? 0);
    $paid = (float)($fee['paid_amount'] ?? 0);
    $discount = (float)($fee['discount_amount'] ?? 0);

    return round(max(0, $amount - $paid - $discount), 2);
}

/**
 * 收费单状态：按实收与减免金额推导，避免手填状态与金额脱节。
 *
 * @param array<string, mixed> $fee
 */
function fee_status_of(array $fee): string
{
    if (($fee['status'] ?? '') === '已作废') {
        return '已作废';
    }

    $amount = round((float)($fee['amount'] ?? 0), 2);
    $paid = round((float)($fee['paid_amount'] ?? 0), 2);
    $discount = round((float)($fee['discount_amount'] ?? 0), 2);

    if ($paid > 0 && $paid + $discount >= $amount - 0.001) {
        return '已缴';
    }
    if ($paid <= 0 && $discount > 0 && $discount >= $amount - 0.001) {
        return '已减免';
    }
    if ($paid > 0) {
        return '部分缴';
    }

    return '未缴';
}

/**
 * 合同当前状态：终止优先，其次按到期日与 60 天提醒窗口计算。
 */
function contract_status_of(string $status, string $endDate, ?string $today = null): string
{
    if ($status === '已终止') {
        return '已终止';
    }

    $today = $today ?? date('Y-m-d');
    $endTs = strtotime($endDate);
    $todayTs = strtotime($today);

    if ($endTs === false || $todayTs === false) {
        return '履行中';
    }
    if ($endTs < $todayTs) {
        return '已到期';
    }
    if ($endTs - $todayTs <= 60 * 86400) {
        return '即将到期';
    }

    return '履行中';
}

/**
 * 车位状态：按有效期止推算，到期前 30 天进入提醒队列。
 */
function parking_status_of(string $validTo, ?string $today = null): string
{
    $today = $today ?? date('Y-m-d');
    $endTs = strtotime($validTo);
    $todayTs = strtotime($today);

    if ($endTs === false || $todayTs === false) {
        return '正常';
    }
    if ($endTs < $todayTs) {
        return '已过期';
    }
    if ($endTs - $todayTs <= 30 * 86400) {
        return '即将到期';
    }

    return '正常';
}

/**
 * 按卡类型推算续期后的有效期止。
 */
function parking_renewed_to(string $cardType, string $validTo, ?string $today = null): string
{
    $today = $today ?? date('Y-m-d');
    $base = strtotime($validTo);
    $todayTs = strtotime($today);
    if ($base === false || $todayTs === false || $base < $todayTs) {
        $base = $todayTs;
    }

    $add = match ($cardType) {
        '年卡' => '+1 year',
        '季卡' => '+3 months',
        default => '+1 month',
    };

    return date('Y-m-d', strtotime($add, $base));
}

/**
 * 命令行输出统一转 UTF-8：Windows 控制台为 GBK，直接 json_encode 会失败。
 */
function cmd_output(array $lines): string
{
    $clean = [];
    foreach ($lines as $line) {
        $line = (string)$line;
        if ($line !== '' && DIRECTORY_SEPARATOR === '\\') {
            $line = mb_convert_encoding($line, 'UTF-8', 'GBK');
        }
        $clean[] = $line;
    }
    return implode("\n", $clean);
}
