<?php
/**
 * 和裕物业服务平台 - 系统设置 / 物业账号
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$user = current_user();
$roleOptions = ['系统管理员', '物业主管', '客服专员'];
$isAdmin = ($user['role'] ?? '') === '系统管理员';
$notice = '';
$noticeError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $action = post_param('action');

    if ($action === 'change_password') {
        $oldPassword = (string)($_POST['old_password'] ?? '');
        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');

        if ($oldPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $noticeError = '请完整填写原口令与新口令。';
        } elseif (mb_strlen($newPassword) < 8) {
            $noticeError = '新口令长度不得少于 8 位。';
        } elseif ($newPassword !== $confirmPassword) {
            $noticeError = '两次输入的新口令不一致。';
        } else {
            $stmt = $pdo->prepare('SELECT password FROM users WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => (int)$user['id']]);
            $hash = (string)$stmt->fetchColumn();

            if ($hash === '' || !password_verify($oldPassword, $hash)) {
                $noticeError = '原口令不正确，请重新输入。';
            } else {
                $stmt = $pdo->prepare('UPDATE users SET password = :password WHERE id = :id');
                $stmt->execute([':password' => password_hash($newPassword, PASSWORD_DEFAULT), ':id' => (int)$user['id']]);
                $notice = '登录口令已更新，下次登录请使用新口令。';
            }
        }
    } elseif ($action === 'create_user') {
        if (!$isAdmin) {
            $noticeError = '仅系统管理员可以开通新账号。';
        } else {
            $newUsername = post_param('username');
            $newDisplayName = post_param('display_name');
            $newRole = post_param('role');
            $newPassword = (string)($_POST['new_password'] ?? '');

            if ($newUsername === '' || $newDisplayName === '' || $newPassword === '') {
                $noticeError = '请完整填写登录账号、姓名、岗位角色与初始口令。';
            } elseif (!filter_var($newUsername, FILTER_VALIDATE_EMAIL)) {
                $noticeError = '登录账号需为有效的邮箱地址。';
            } elseif (mb_strlen($newDisplayName) > 20) {
                $noticeError = '姓名长度不得超过 20 个字符。';
            } elseif (!in_array($newRole, $roleOptions, true)) {
                $noticeError = '岗位角色不在允许范围内。';
            } elseif (mb_strlen($newPassword) < 8) {
                $noticeError = '初始口令长度不得少于 8 位。';
            } else {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = :username');
                $stmt->execute([':username' => $newUsername]);
                if ((int)$stmt->fetchColumn() > 0) {
                    $noticeError = '该登录账号已存在，请更换账号。';
                } else {
                    $stmt = $pdo->prepare('INSERT INTO users (username, password, display_name, role, created_at) VALUES (:username, :password, :display_name, :role, :created_at)');
                    $stmt->execute([
                        ':username' => $newUsername,
                        ':password' => password_hash($newPassword, PASSWORD_DEFAULT),
                        ':display_name' => $newDisplayName,
                        ':role' => $newRole,
                        ':created_at' => date('Y-m-d H:i:s'),
                    ]);
                    $notice = '账号 ' . $newUsername . ' 已开通，请通知本人首次登录后修改初始口令。';
                }
            }
        }
    } elseif ($action === 'update_role') {
        $targetId = (int)post_param('user_id', '0');
        $newRole = post_param('role');

        if (!$isAdmin) {
            $noticeError = '仅系统管理员可以调整岗位角色。';
        } elseif ($targetId === (int)($user['id'] ?? 0)) {
            $noticeError = '不能调整本人账号的角色，请由其他管理员办理。';
        } elseif (!in_array($newRole, $roleOptions, true)) {
            $noticeError = '岗位角色不在允许范围内。';
        } else {
            $stmt = $pdo->prepare('SELECT username FROM users WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $targetId]);
            $targetUsername = (string)$stmt->fetchColumn();
            if ($targetUsername === '') {
                $noticeError = '未找到对应的账号。';
            } else {
                $stmt = $pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
                $stmt->execute([':role' => $newRole, ':id' => $targetId]);
                $notice = '账号 ' . $targetUsername . ' 的角色已调整为「' . $newRole . '」。';
            }
        }
    } elseif ($action === 'update_profile') {
        $displayName = post_param('display_name');
        if ($displayName === '') {
            $noticeError = '姓名不能为空。';
        } elseif (mb_strlen($displayName) > 20) {
            $noticeError = '姓名长度不得超过 20 个字符。';
        } else {
            $stmt = $pdo->prepare('UPDATE users SET display_name = :display_name WHERE id = :id');
            $stmt->execute([':display_name' => $displayName, ':id' => (int)$user['id']]);
            $_SESSION['display_name'] = $displayName;
            $notice = '个人资料已保存。';
        }
    }
}

$stmt = $pdo->prepare('SELECT id, username, display_name, role, created_at FROM users ORDER BY id ASC');
$stmt->execute();
$users = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT setting_key, setting_value, category, updated_at FROM platform_settings ORDER BY id ASC');
$stmt->execute();
$settings = $stmt->fetchAll();

$user = current_user();

render_header('系统设置', 'settings');
?>
<?php if ($notice !== ''): ?>
<div class="notice"><?= e($notice) ?></div>
<?php endif; ?>
<?php if ($noticeError !== ''): ?>
<div class="notice notice-error"><?= e($noticeError) ?></div>
<?php endif; ?>

<div class="grid grid-2" style="align-items:start;margin-bottom:18px;">
    <div class="card">
        <div class="card-head">
            <h2>个人信息</h2>
            <span class="card-sub"><?= e($user['role'] ?? '') ?></span>
        </div>
        <div class="card-body">
            <dl class="detail-list" style="grid-template-columns:1fr;">
                <div class="dl-row"><dt>登录账号</dt><dd><?= e($user['username'] ?? '') ?></dd></div>
                <div class="dl-row"><dt>当前姓名</dt><dd><?= e($user['display_name'] ?? '') ?></dd></div>
                <div class="dl-row"><dt>岗位角色</dt><dd><?= e($user['role'] ?? '') ?></dd></div>
            </dl>
            <form method="post" action="/settings.php" style="margin-top:16px;">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="update_profile">
                <div class="form-grid" style="grid-template-columns:1fr;">
                    <div class="field">
                        <label for="display_name">显示姓名</label>
                        <input type="text" id="display_name" name="display_name" value="<?= e($user['display_name'] ?? '') ?>" maxlength="20" required>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn">保存资料</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>修改登录口令</h2>
            <span class="card-sub">建议每 90 天更换一次</span>
        </div>
        <div class="card-body">
            <form method="post" action="/settings.php" autocomplete="off">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="change_password">
                <div class="form-grid" style="grid-template-columns:1fr;">
                    <div class="field">
                        <label for="old_password">原口令</label>
                        <input type="password" id="old_password" name="old_password" required>
                    </div>
                    <div class="field">
                        <label for="new_password">新口令</label>
                        <input type="password" id="new_password" name="new_password" minlength="8" required>
                    </div>
                    <div class="field">
                        <label for="confirm_password">确认新口令</label>
                        <input type="password" id="confirm_password" name="confirm_password" minlength="8" required>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn">更新口令</button>
                </div>
                <p class="form-note" style="margin-top:10px;">口令至少 8 位，建议包含大小写字母、数字与符号。</p>
            </form>
        </div>
    </div>
</div>

<div class="card" style="margin-bottom:18px;">
    <div class="card-head">
        <h2>物业账号</h2>
        <span class="card-sub">共 <?= count($users) ?> 个账号</span>
    </div>
    <div class="card-body">
        <div class="table-wrap" style="box-shadow:none;">
            <table class="data">
                <thead>
                    <tr><th>登录账号</th><th>姓名</th><th>岗位角色</th><th>开通时间</th><?php if ($isAdmin): ?><th>角色调整</th><?php endif; ?></tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $row): ?>
                    <tr>
                        <td><?= e($row['username']) ?></td>
                        <td><?= e($row['display_name']) ?></td>
                        <td><span class="badge <?= e(status_class($row['role'])) ?>"><?= e($row['role']) ?></span></td>
                        <td class="muted"><?= e($row['created_at']) ?></td>
                        <?php if ($isAdmin): ?>
                        <td>
                            <?php if ((int)$row['id'] === (int)($user['id'] ?? 0)): ?>
                            <span class="muted">本人账号</span>
                            <?php else: ?>
                            <form class="inline-role-form" method="post" action="/settings.php">
                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="update_role">
                                <input type="hidden" name="user_id" value="<?= (int)$row['id'] ?>">
                                <select name="role">
                                    <?php foreach ($roleOptions as $item): ?>
                                    <option value="<?= e($item) ?>"<?= $row['role'] === $item ? ' selected' : '' ?>><?= e($item) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-ghost btn-sm">保存</button>
                            </form>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($isAdmin): ?>
        <form method="post" action="/settings.php" style="margin-top:16px;">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="create_user">
            <div class="form-grid">
                <div class="field">
                    <label for="username">登录账号（邮箱）</label>
                    <input type="text" id="username" name="username" placeholder="如 wang.wei@heyu-prop.cn" required>
                </div>
                <div class="field">
                    <label for="new_display_name">姓名</label>
                    <input type="text" id="new_display_name" name="display_name" maxlength="20" required>
                </div>
                <div class="field">
                    <label for="new_role">岗位角色</label>
                    <select id="new_role" name="role" required>
                        <?php foreach ($roleOptions as $item): ?>
                        <option value="<?= e($item) ?>"><?= e($item) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="new_password">初始口令</label>
                    <input type="password" id="new_password" name="new_password" minlength="8" required>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn">开通账号</button>
            </div>
        </form>
        <p class="form-note" style="margin-top:12px;">系统管理员可在本页开通账号、调整其他账号的岗位角色；新账号首次登录后请修改初始口令。普通账号仅可维护本人姓名与口令。</p>
        <?php else: ?>
        <p class="form-note" style="margin-top:12px;">新增账号与角色调整由系统管理员在「系统设置」页办理；普通账号仅可维护本人姓名与口令。</p>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <h2>业务参数</h2>
        <span class="card-sub">由系统管理员统一维护</span>
    </div>
    <div class="card-body">
        <div class="table-wrap" style="box-shadow:none;">
            <table class="data">
                <thead>
                    <tr><th>参数名称</th><th>参数值</th><th>所属分类</th><th>更新时间</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($settings as $row): ?>
                    <tr>
                        <td><?= e($row['setting_key']) ?></td>
                        <td><?= e($row['setting_value']) ?></td>
                        <td><span class="badge info"><?= e($row['category']) ?></span></td>
                        <td class="muted"><?= e($row['updated_at']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php
render_footer();
