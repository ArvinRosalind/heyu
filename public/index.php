<?php
/**
 * 和裕物业服务平台 - 登录页
 */

require_once __DIR__ . '/../app/bootstrap.php';

if (is_logged_in()) {
    header('Location: /dashboard.php');
    exit;
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $username = post_param('username');
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = '请输入登录账号与口令。';
    } else {
        $user = attempt_login($pdo, $username, $password);
        if ($user === null) {
            $error = '账号或口令不正确，请重新输入。';
        } else {
            login_session($user);
            header('Location: /dashboard.php');
            exit;
        }
    }
}

$token = csrf_token();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>登录 · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<div class="login-page">
    <section class="login-visual">
        <div class="lv-brand">
            <div class="lv-seal">和裕</div>
            <div>
                <strong><?= e(APP_NAME) ?></strong>
                <span><?= e(APP_COMPANY) ?></span>
            </div>
        </div>
        <div class="lv-copy">
            <h2>让每一户的居住服务<br>都有据可查</h2>
            <p>房屋档案、费用收缴、报修工单、设备巡检、合同与停车场管理，统一在一套平台内协同办理。</p>
            <ul class="lv-points">
                <li>房屋与业主档案集中维护，交接与入住状态清晰</li>
                <li>收费单按房号与账期归集，欠费与减免一目了然</li>
                <li>报修受理、派单、回访全流程留痕</li>
                <li>设备巡检与合同到期提前提醒，减少遗漏</li>
            </ul>
        </div>
        <div class="lv-foot">广东和裕物业管理有限公司 · 内部业务系统</div>
    </section>
    <section class="login-panel">
        <div class="login-card">
            <p class="lc-eyebrow">PROPERTY SERVICE</p>
            <h1>账号登录</h1>
            <p class="lc-sub">请使用物业服务中心分配的账号进入平台</p>

            <?php if ($error !== ''): ?>
            <div class="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" action="/index.php" autocomplete="off">
                <input type="hidden" name="_csrf" value="<?= e($token) ?>">
                <div class="form-row">
                    <label for="username">登录账号</label>
                    <input type="text" id="username" name="username" value="<?= e($username) ?>" placeholder="姓名拼音@heyu-prop.cn" required>
                </div>
                <div class="form-row">
                    <label for="password">登录口令</label>
                    <input type="password" id="password" name="password" placeholder="请输入口令" required>
                </div>
                <button type="submit" class="btn">登录平台</button>
            </form>

            <p class="lc-tip">账号由物业服务中心统一开通，忘记口令请联系系统管理员重置。</p>
        </div>
    </section>
</div>
</body>
</html>
