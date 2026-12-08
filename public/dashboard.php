<?php
/**
 * 和裕物业服务平台 - 工作台
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$user = current_user();

$roomTotal = (int)db_scalar($pdo, 'SELECT COUNT(*) FROM rooms');
$roomOccupied = (int)db_scalar($pdo, "SELECT COUNT(*) FROM rooms WHERE occupancy = '已入住'");
$roomVacant = (int)db_scalar($pdo, "SELECT COUNT(*) FROM rooms WHERE occupancy = '空置'");
$roomRenovating = (int)db_scalar($pdo, "SELECT COUNT(*) FROM rooms WHERE occupancy = '装修中'");
$roomArea = (float)db_scalar($pdo, 'SELECT COALESCE(SUM(area), 0) FROM rooms');
$occupancyRate = $roomTotal > 0 ? $roomOccupied / $roomTotal * 100 : 0;

// 费用口径：应收 = 单据金额；实收 / 减免来自金额字段；欠费 = 应收 - 实收 - 减免。
// 已作废单据不计入任何口径。
$feeTotal = (float)db_scalar($pdo, "SELECT COALESCE(SUM(amount), 0) FROM fees WHERE status <> '已作废'");
$feePaid = (float)db_scalar($pdo, "SELECT COALESCE(SUM(paid_amount), 0) FROM fees WHERE status <> '已作废'");
$feeDiscount = (float)db_scalar($pdo, "SELECT COALESCE(SUM(discount_amount), 0) FROM fees WHERE status <> '已作废'");
$feeUnpaid = (float)db_scalar(
    $pdo,
    "SELECT COALESCE(SUM(MAX(amount - paid_amount - discount_amount, 0)), 0) FROM fees WHERE status <> '已作废'"
);
$feeCount = (int)db_scalar($pdo, "SELECT COUNT(*) FROM fees WHERE status <> '已作废'");
$feePeriodFrom = (string)db_scalar($pdo, "SELECT MIN(period) FROM fees WHERE status <> '已作废'");
$feePeriodTo = (string)db_scalar($pdo, "SELECT MAX(period) FROM fees WHERE status <> '已作废'");

$openOrders = (int)db_scalar($pdo, "SELECT COUNT(*) FROM work_orders WHERE status IN ('待受理', '处理中')");
$monthlyDone = (int)db_scalar($pdo, "SELECT COUNT(*) FROM work_orders WHERE status IN ('已完成', '已回访')");

$abnormal = (int)db_scalar($pdo, "SELECT COUNT(*) FROM inspections WHERE result <> '正常'");
$inspectTotal = (int)db_scalar($pdo, 'SELECT COUNT(*) FROM inspections');

$contractAmount = (float)db_scalar($pdo, 'SELECT COALESCE(SUM(amount), 0) FROM contracts');
$contractCount = (int)db_scalar($pdo, 'SELECT COUNT(*) FROM contracts');

$parkingTotal = (int)db_scalar($pdo, 'SELECT COUNT(*) FROM parking');
$parkingRows = db_rows($pdo, 'SELECT valid_to FROM parking');
$parkingRenew = 0;
foreach ($parkingRows as $row) {
    if (parking_status_of((string)$row['valid_to']) !== '正常') {
        $parkingRenew++;
    }
}

$stmt = $pdo->prepare('SELECT order_no, room_no, repair_type, accepted_at, handler, status FROM work_orders ORDER BY accepted_at DESC LIMIT 6');
$stmt->execute();
$recentOrders = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT bill_no, room_no, fee_type, period, amount, paid_amount, discount_amount, status FROM fees WHERE status <> '已作废' ORDER BY created_at DESC LIMIT 6");
$stmt->execute();
$recentFees = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT inspect_no, device_name, inspector, inspect_at, result FROM inspections ORDER BY inspect_at DESC LIMIT 5');
$stmt->execute();
$recentInspections = $stmt->fetchAll();

// 合同提醒：按到期日升序，状态按到期日实时计算，已到期合同带红色标识。
$stmt = $pdo->prepare("SELECT contract_no, partner, end_date, amount, status FROM contracts WHERE status <> '已终止' ORDER BY end_date ASC LIMIT 4");
$stmt->execute();
$expiringContracts = $stmt->fetchAll();

$collectRate = ($feeTotal - $feeDiscount) > 0 ? ($feePaid / ($feeTotal - $feeDiscount)) * 100 : 0;

render_header('工作台', 'dashboard');
?>
<div class="grid grid-4" style="margin-bottom:18px;">
    <div class="stat">
        <p class="stat-label">在管房屋</p>
        <p class="stat-value"><?= $roomTotal ?><span class="unit">套</span></p>
        <p class="stat-foot">建筑面积合计 <?= e(area_text($roomArea)) ?> ㎡</p>
    </div>
    <div class="stat">
        <p class="stat-label">入住 / 空置（另装修中）</p>
        <p class="stat-value"><?= $roomOccupied ?><span class="unit">/ <?= $roomVacant ?> / <?= $roomRenovating ?> 套</span></p>
        <p class="stat-foot">入住率 <?= e(number_format($occupancyRate, 1)) ?>%（装修中 <?= $roomRenovating ?> 套不计入住，合计 <?= $roomTotal ?> 套）</p>
    </div>
    <div class="stat">
        <p class="stat-label">待办工单</p>
        <p class="stat-value"><?= $openOrders ?><span class="unit">单</span></p>
        <p class="stat-foot">已完结 <?= $monthlyDone ?> 单</p>
    </div>
    <div class="stat">
        <p class="stat-label">累计收缴率</p>
        <p class="stat-value"><?= e(number_format($collectRate, 1)) ?><span class="unit">%</span></p>
        <p class="stat-foot">欠费金额 <?= e(money($feeUnpaid)) ?> 元</p>
    </div>
</div>

<div class="grid grid-2" style="margin-bottom:18px;">
    <div class="card">
        <div class="card-head">
            <h2>收费概况</h2>
            <span class="card-sub"><?= e($feePeriodFrom) ?> 至 <?= e($feePeriodTo) ?> · 应收单 <?= $feeCount ?> 张</span>
        </div>
        <div class="card-body">
            <div class="summary-bar" style="margin-bottom:14px;box-shadow:none;padding:0;border:none;background:transparent;">
                <div class="sb-item"><span class="sb-label">应收合计</span><strong><?= e(money($feeTotal)) ?> 元</strong></div>
                <div class="sb-item"><span class="sb-label">已收金额</span><strong><?= e(money($feePaid)) ?> 元</strong></div>
                <div class="sb-item"><span class="sb-label">已减免</span><strong><?= e(money($feeDiscount)) ?> 元</strong></div>
                <div class="sb-item"><span class="sb-label">欠费金额</span><strong><?= e(money($feeUnpaid)) ?> 元</strong></div>
            </div>
            <div class="table-wrap" style="box-shadow:none;">
                <table class="data">
                    <thead>
                        <tr>
                            <th>收费单号</th>
                            <th>房号</th>
                            <th>费用类型</th>
                            <th class="num">应收（元）</th>
                            <th class="num">已收（元）</th>
                            <th>状态</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentFees as $row): ?>
                        <tr>
                            <td><?= e($row['bill_no']) ?></td>
                            <td><?= e($row['room_no']) ?></td>
                            <td><?= e($row['fee_type']) ?></td>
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
        <div class="card-head">
            <h2>最新报修</h2>
            <a class="card-sub" href="/repairs.php">全部工单</a>
        </div>
        <div class="card-body">
            <ul class="timeline">
                <?php foreach ($recentOrders as $row): ?>
                <li>
                    <span class="tl-time"><?= e($row['accepted_at']) ?> · <?= e($row['order_no']) ?></span>
                    <span class="tl-title"><?= e($row['room_no']) ?> · <?= e($row['repair_type']) ?></span>
                    <span class="muted" style="font-size:12.5px;color:var(--ink-soft);">处理人 <?= e($row['handler']) ?> · <?= e($row['status']) ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>

<div class="grid grid-3">
    <div class="card">
        <div class="card-head">
            <h2>设备巡检</h2>
            <span class="card-sub">异常 <?= (int)$abnormal ?> 项</span>
        </div>
        <div class="card-body">
            <table class="data" style="min-width:0;">
                <tbody>
                    <?php foreach ($recentInspections as $row): ?>
                    <tr>
                        <td>
                            <strong><?= e($row['device_name']) ?></strong>
                            <div class="muted"><?= e($row['inspect_at']) ?> · <?= e($row['inspector']) ?></div>
                        </td>
                        <td style="text-align:right;"><span class="badge <?= e(status_class($row['result'])) ?>"><?= e($row['result']) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p class="form-note" style="margin-top:12px;">累计巡检 <?= $inspectTotal ?> 次，异常设备已同步工程管理部。</p>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>合同到期提醒</h2>
            <span class="card-sub">共 <?= $contractCount ?> 份</span>
        </div>
        <div class="card-body">
            <table class="data" style="min-width:0;">
                <tbody>
                    <?php foreach ($expiringContracts as $row): ?>
                    <?php $cStatus = contract_status_of((string)$row['status'], (string)$row['end_date']); ?>
                    <tr>
                        <td>
                            <strong><?= e($row['partner']) ?></strong>
                            <div class="muted"><?= e($row['contract_no']) ?> · 到期 <?= e($row['end_date']) ?></div>
                        </td>
                        <td style="text-align:right;"><span class="badge <?= e(status_class($cStatus)) ?>"><?= e($cStatus) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p class="form-note" style="margin-top:12px;">合同金额合计 <?= e(money($contractAmount)) ?> 元。</p>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>停车场</h2>
            <span class="card-sub">在册 <?= $parkingTotal ?> 个车位</span>
        </div>
        <div class="card-body">
            <p class="form-note" style="margin-bottom:12px;">月卡、季卡与年卡按有效期自动核算，到期前 30 天进入提醒队列。</p>
            <div class="stat" style="border-left-color:var(--danger);box-shadow:none;">
                <p class="stat-label">需要续费</p>
                <p class="stat-value"><?= $parkingRenew ?><span class="unit">个车位</span></p>
                <p class="stat-foot">含已过期与 30 天内到期，请客服专员联系车主办理续期</p>
            </div>
            <p class="form-note" style="margin-top:12px;">当前登录：<?= e($user['display_name'] ?? '') ?> · <?= e($user['role'] ?? '') ?></p>
        </div>
    </div>
</div>
<?php
render_footer();
