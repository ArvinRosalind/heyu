<?php
/**
 * 和裕物业服务平台 - 房屋详情
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$id = (int)query_param('id', '0');

$stmt = $pdo->prepare('SELECT * FROM rooms WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$room = $stmt->fetch();

if (!$room) {
    http_response_code(404);
    render_header('房屋不存在', 'rooms');
    ?>
    <div class="card">
        <div class="card-body">
            <p class="form-note">未找到对应的房屋档案，可能已被撤档，请返回列表重新选择。</p>
            <p style="margin-top:14px;"><a class="btn btn-ghost" href="/rooms.php">返回房屋档案</a></p>
        </div>
    </div>
    <?php
    render_footer();
    exit;
}

$stmt = $pdo->prepare('SELECT bill_no, fee_type, period, amount, paid_amount, discount_amount, status, due_date FROM fees WHERE room_no = :room_no ORDER BY period DESC LIMIT 8');
$stmt->execute([':room_no' => $room['room_no']]);
$roomFees = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT order_no, repair_type, accepted_at, handler, status FROM work_orders WHERE room_no = :room_no ORDER BY accepted_at DESC LIMIT 6');
$stmt->execute([':room_no' => $room['room_no']]);
$roomOrders = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT COALESCE(SUM(MAX(amount - paid_amount - discount_amount, 0)), 0) FROM fees WHERE room_no = :room_no AND status <> '已作废'");
$stmt->execute([':room_no' => $room['room_no']]);
$roomArrears = (float)$stmt->fetchColumn();

// 车位按房号关联，不再用业主姓名匹配，避免同名或员工账号串数据。
$stmt = $pdo->prepare('SELECT space_no, plate_no, card_type, valid_to FROM parking WHERE room_no = :room_no LIMIT 3');
$stmt->execute([':room_no' => $room['room_no']]);
$roomParking = $stmt->fetchAll();

render_header('房屋详情', 'rooms');
?>
<div class="detail-head">
    <div>
        <h2 class="detail-title"><?= e($room['room_no']) ?> · <?= e($room['layout']) ?></h2>
        <p class="detail-sub"><?= e($room['building']) ?> <?= (int)$room['floor'] ?> 层 · 接管日期 <?= e(cn_date($room['handover_date'])) ?></p>
    </div>
    <div class="page-head-side">
        <span class="badge <?= e(status_class($room['occupancy'])) ?>"><?= e($room['occupancy']) ?></span>
        <a class="btn btn-ghost btn-sm" href="/rooms.php">返回列表</a>
    </div>
</div>

<div class="grid grid-3" style="margin-bottom:18px;">
    <div class="stat">
        <p class="stat-label">建筑面积</p>
        <p class="stat-value"><?= e(area_text($room['area'])) ?><span class="unit">㎡</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">当前欠费</p>
        <p class="stat-value"><?= e(money($roomArrears)) ?><span class="unit">元</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">报修记录</p>
        <p class="stat-value"><?= count($roomOrders) ?><span class="unit">单</span></p>
    </div>
</div>

<div class="grid grid-2" style="margin-bottom:18px;">
    <div class="card">
        <div class="card-head"><h2>房屋信息</h2></div>
        <div class="card-body">
            <dl class="detail-list">
                <div class="dl-row"><dt>房号</dt><dd><?= e($room['room_no']) ?></dd></div>
                <div class="dl-row"><dt>楼栋</dt><dd><?= e($room['building']) ?></dd></div>
                <div class="dl-row"><dt>楼层</dt><dd><?= (int)$room['floor'] ?> 层</dd></div>
                <div class="dl-row"><dt>户型</dt><dd><?= e($room['layout']) ?></dd></div>
                <div class="dl-row"><dt>建筑面积</dt><dd><?= e(area_text($room['area'])) ?> ㎡</dd></div>
                <div class="dl-row"><dt>入住状态</dt><dd><?= e($room['occupancy']) ?></dd></div>
                <div class="dl-row"><dt>接管日期</dt><dd><?= e($room['handover_date']) ?></dd></div>
                <div class="dl-row"><dt>建档时间</dt><dd><?= e($room['created_at']) ?></dd></div>
            </dl>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>业主与车位</h2></div>
        <div class="card-body">
            <dl class="detail-list">
                <div class="dl-row"><dt>业主姓名</dt><dd><?= e($room['owner_name']) ?></dd></div>
                <div class="dl-row"><dt>联系电话</dt><dd><?= e($room['owner_phone']) ?></dd></div>
            </dl>
            <?php if ($roomParking): ?>
            <table class="data" style="min-width:0;margin-top:14px;">
                <tbody>
                    <?php foreach ($roomParking as $row): ?>
                    <tr>
                        <td>
                            <strong><?= e($row['space_no']) ?></strong>
                            <div class="muted"><?= e($row['plate_no']) ?> · <?= e($row['card_type']) ?></div>
                        </td>
                        <td style="text-align:right;">
                            <?php $pStatus = parking_status_of((string)$row['valid_to']); ?>
                            <span class="badge <?= e(status_class($pStatus)) ?>"><?= e($pStatus) ?></span>
                            <div class="muted">有效期至 <?= e($row['valid_to']) ?></div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <p class="form-note" style="margin-top:14px;">该业主暂未登记固定车位。</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head"><h2>收费记录</h2><a class="card-sub" href="/fees.php?room_no=<?= e($room['room_no']) ?>">费用收缴</a></div>
        <div class="card-body">
            <div class="table-wrap" style="box-shadow:none;">
                <table class="data">
                    <thead>
                        <tr><th>收费单号</th><th>费用类型</th><th>账期</th><th class="num">应收（元）</th><th class="num">已收（元）</th><th>状态</th></tr>
                    </thead>
                    <tbody>
                        <?php if (!$roomFees): ?>
                        <tr><td colspan="6" class="table-empty">暂无收费记录。</td></tr>
                        <?php endif; ?>
                        <?php foreach ($roomFees as $row): ?>
                        <tr>
                            <td><?= e($row['bill_no']) ?></td>
                            <td><?= e($row['fee_type']) ?></td>
                            <td><?= e($row['period']) ?></td>
                            <td class="num"><?= e(money($row['amount'])) ?></td>
                            <td class="num"><?= e(money($row['paid_amount'])) ?></td>
                            <td><span class="badge <?= e(status_class(fee_status_of($row))) ?>"><?= e(fee_status_of($row)) ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>报修记录</h2><a class="card-sub" href="/repairs.php?room_no=<?= e($room['room_no']) ?>">报修工单</a></div>
        <div class="card-body">
            <div class="table-wrap" style="box-shadow:none;">
                <table class="data">
                    <thead>
                        <tr><th>工单号</th><th>报修类型</th><th>受理时间</th><th>处理人</th><th>状态</th></tr>
                    </thead>
                    <tbody>
                        <?php if (!$roomOrders): ?>
                        <tr><td colspan="5" class="table-empty">暂无报修记录。</td></tr>
                        <?php endif; ?>
                        <?php foreach ($roomOrders as $row): ?>
                        <tr>
                            <td><?= e($row['order_no']) ?></td>
                            <td><?= e($row['repair_type']) ?></td>
                            <td class="muted"><?= e($row['accepted_at']) ?></td>
                            <td><?= e($row['handler']) ?></td>
                            <td><span class="badge <?= e(status_class($row['status'])) ?>"><?= e($row['status']) ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php
render_footer();
