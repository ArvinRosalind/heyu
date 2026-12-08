<?php
/**
 * 和裕物业服务平台 - 停车场管理（列表 + 筛选 + 续期）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$notice = '';
$noticeError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $action = post_param('action');
    $parkingId = (int)post_param('id', '0');

    $stmt = $pdo->prepare('SELECT * FROM parking WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $parkingId]);
    $space = $stmt->fetch();

    if (!$space) {
        $noticeError = '未找到对应的车位，请刷新后重试。';
    } elseif ($action === 'renew') {
        $newTo = post_param('valid_to');
        $toTs = $newTo !== '' ? strtotime($newTo) : false;
        $todayTs = strtotime(date('Y-m-d'));
        $currentTs = strtotime((string)$space['valid_to']);

        if ($toTs === false) {
            $noticeError = '请填写续期后的有效期止。';
        } elseif ($currentTs !== false && $toTs <= $currentTs) {
            $noticeError = '续期后的有效期止必须晚于当前有效期。';
        } elseif ($toTs <= $todayTs) {
            $noticeError = '续期后的有效期止必须晚于今天。';
        } else {
            $status = parking_status_of(date('Y-m-d', $toTs));
            $stmt = $pdo->prepare('UPDATE parking SET valid_to = :valid_to, status = :status WHERE id = :id');
            $stmt->execute([':valid_to' => date('Y-m-d', $toTs), ':status' => $status, ':id' => $parkingId]);
            $notice = '车位 ' . $space['space_no'] . ' 已续期至 ' . date('Y-m-d', $toTs) . '，状态为「' . $status . '」。';
        }
    } else {
        $noticeError = '未识别的操作。';
    }
}

$keyword = query_param('keyword');
$cardType = query_param('card_type');
$status = query_param('status');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(space_no LIKE :kw OR plate_no LIKE :kw OR owner_name LIKE :kw OR room_no LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($cardType !== '') {
    $where[] = 'card_type = :card_type';
    $params[':card_type'] = $cardType;
}

$sql = 'SELECT * FROM parking';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY space_no ASC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// 状态按有效期止实时计算，筛选在内存中完成，不依赖手填状态字段。
$normalCount = 0;
$expiringCount = 0;
$expiredCount = 0;
$filtered = [];
foreach ($rows as $row) {
    $computed = parking_status_of((string)$row['valid_to']);
    $row['computed_status'] = $computed;
    if ($computed === '正常') {
        $normalCount++;
    } elseif ($computed === '即将到期') {
        $expiringCount++;
    } else {
        $expiredCount++;
    }
    if ($status !== '' && $computed !== $status) {
        continue;
    }
    $filtered[] = $row;
}
$rows = $filtered;

$cardTypes = db_column($pdo, 'SELECT DISTINCT card_type FROM parking ORDER BY card_type');
$statusOptions = ['正常', '即将到期', '已过期'];

render_header('停车场管理', 'parking');
?>
<?php if ($notice !== ''): ?>
<div class="notice"><?= e($notice) ?></div>
<?php endif; ?>
<?php if ($noticeError !== ''): ?>
<div class="notice notice-error"><?= e($noticeError) ?></div>
<?php endif; ?>

<div class="grid grid-4" style="margin-bottom:18px;">
    <div class="stat">
        <p class="stat-label">筛选结果 · 车位</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">个</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">正常在期</p>
        <p class="stat-value"><?= $normalCount ?><span class="unit">个</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">即将到期</p>
        <p class="stat-value"><?= $expiringCount ?><span class="unit">个</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">已过期</p>
        <p class="stat-value"><?= $expiredCount ?><span class="unit">个</span></p>
    </div>
</div>

<form class="toolbar" method="get" action="/parking.php">
    <div class="field field-wide">
        <label for="keyword">车位号 / 车牌号 / 车主 / 房号</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 P-B-011 或 粤A 9C4L6">
    </div>
    <div class="field">
        <label for="card_type">月卡类型</label>
        <select id="card_type" name="card_type">
            <option value="">全部类型</option>
            <?php foreach ($cardTypes as $item): ?>
            <option value="<?= e($item) ?>"<?= $cardType === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="status">有效期状态</label>
        <select id="status" name="status">
            <option value="">全部状态</option>
            <?php foreach ($statusOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $status === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn">筛选</button>
    <a class="btn btn-ghost" href="/parking.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>车位号</th>
                <th>房号</th>
                <th>车牌号</th>
                <th>车主</th>
                <th>月卡类型</th>
                <th>有效期起</th>
                <th>有效期止</th>
                <th>状态</th>
                <th class="num">参考月费（元）</th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr><td colspan="10" class="table-empty">未找到符合条件的车位，请调整筛选条件。</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <?php $pStatus = $row['computed_status']; ?>
            <tr>
                <td><strong><?= e($row['space_no']) ?></strong></td>
                <td><?= e($row['room_no']) ?></td>
                <td><?= e($row['plate_no']) ?></td>
                <td><?= e($row['owner_name']) ?></td>
                <td><?= e($row['card_type']) ?></td>
                <td class="muted"><?= e($row['valid_from']) ?></td>
                <td class="muted"><?= e($row['valid_to']) ?></td>
                <td><span class="badge <?= e(status_class($pStatus)) ?>"><?= e($pStatus) ?></span></td>
                <td class="num">
                    <?php
                    $price = ['月卡' => 300.00, '季卡' => 285.00, '年卡' => 270.00];
                    echo e(money($price[$row['card_type']] ?? 300.00));
                    ?>
                </td>
                <td>
                    <div class="row-ops">
                        <details class="op-details">
                            <summary class="btn btn-ghost btn-sm">续期</summary>
                            <form class="op-form" method="post" action="/parking.php">
                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="renew">
                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                <label>新有效期止（<?= e($row['card_type']) ?>）</label>
                                <input type="date" name="valid_to" value="<?= e(parking_renewed_to((string)$row['card_type'], (string)$row['valid_to'])) ?>" required>
                                <button type="submit" class="btn btn-sm">保存续期</button>
                            </form>
                        </details>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="card" style="margin-top:18px;">
    <div class="card-head"><h2>收费口径</h2></div>
    <div class="card-body">
        <p class="form-note">
            车位月费按卡类型折算月度单价：月卡 300.00 元/月，季卡 855.00 元/季（折合 285.00 元/月），年卡 3,240.00 元/年（折合 270.00 元/月）。
            状态按有效期止自动核算：已过期为「已过期」，30 天内到期为「即将到期」，其余为「正常」；续期时按卡类型在到期日基础上顺延。
        </p>
    </div>
</div>
<?php
render_footer();
