<?php
/**
 * 和裕物业服务平台 - 页面框架（页头 / 页脚 / 状态样式）
 */

declare(strict_types=1);

/**
 * 输出页面头部与左侧导航。
 *
 * @param string $title  页面标题
 * @param string $active 当前导航标识
 */
function render_header(string $title, string $active = ''): void
{
    $user = current_user();
    $nav = [
        'dashboard' => ['/dashboard.php', '工作台', '台'],
        'rooms' => ['/rooms.php', '房屋档案', '房'],
        'fees' => ['/fees.php', '费用收缴', '费'],
        'repairs' => ['/repairs.php', '报修工单', '修'],
        'inspections' => ['/inspections.php', '设备巡检', '巡'],
        'contracts' => ['/contracts.php', '合同管理', '约'],
        'parking' => ['/parking.php', '停车场管理', '车'],
        'settings' => ['/settings.php', '系统设置', '设'],
    ];
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <div class="brand">
            <div class="brand-mark">和裕</div>
            <div class="brand-text">
                <strong><?= e(APP_NAME) ?></strong>
                <span><?= e(APP_COMPANY) ?></span>
            </div>
        </div>
        <nav class="nav">
            <?php foreach ($nav as $key => $item): ?>
            <a class="nav-item<?= $active === $key ? ' is-active' : '' ?>" href="<?= e($item[0]) ?>">
                <span class="nav-glyph"><?= e($item[2]) ?></span>
                <span><?= e($item[1]) ?></span>
            </a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-foot">
            <div class="user-card">
                <div class="user-avatar"><?= e(mb_substr((string)($user['display_name'] ?? '用'), 0, 1)) ?></div>
                <div class="user-meta">
                    <strong><?= e($user['display_name'] ?? '') ?></strong>
                    <span><?= e($user['role'] ?? '') ?></span>
                </div>
            </div>
            <a class="logout-link" href="/logout.php">退出登录</a>
        </div>
    </aside>
    <main class="main">
        <header class="page-head">
            <div>
                <p class="page-eyebrow"><?= e(APP_COMPANY) ?></p>
                <h1><?= e($title) ?></h1>
            </div>
            <div class="page-head-side">
                <span class="clock"><?= e(date('Y年m月d日')) ?></span>
            </div>
        </header>
        <div class="page-body">
<?php
}

/**
 * 输出页面尾部。
 */
function render_footer(): void
{
    ?>
        </div>
        <footer class="page-foot">
            <span>© <?= e(date('Y')) ?> <?= e(APP_COMPANY) ?> · <?= e(APP_NAME) ?></span>
            <span>服务热线 020-8765 4321</span>
        </footer>
    </main>
</div>
</body>
</html>
<?php
}

/**
 * 状态徽标样式名。
 */
function status_class(string $status): string
{
    $map = [
        '已入住' => 'ok',
        '空置' => 'info',
        '装修中' => 'warn',
        '已缴' => 'ok',
        '未缴' => 'danger',
        '部分缴' => 'warn',
        '已减免' => 'info',
        '已完成' => 'ok',
        '已回访' => 'info',
        '处理中' => 'warn',
        '待受理' => 'danger',
        '正常' => 'ok',
        '异常' => 'danger',
        '待复检' => 'warn',
        '履行中' => 'ok',
        '即将到期' => 'warn',
        '已过期' => 'danger',
        '已到期' => 'danger',
        '已终止' => 'info',
        '已作废' => 'info',
        '系统管理员' => 'ok',
        '物业主管' => 'info',
        '客服专员' => 'info',
    ];

    return $map[$status] ?? 'info';
}
