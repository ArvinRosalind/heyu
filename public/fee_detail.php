<?php
/**
 * 和裕物业服务平台 - 收费单详情
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$id = (int)query_param('id', '0');

$stmt = $pdo->prepare('SELECT * FROM fees WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$fee = $stmt->fetch();

if (!$fee) {
    http_response_code(404);
    render_header('收费单不存在', 'fees');
    ?>
    <div class="card">
        <div class="card-body">
            <p class="form-note">未找到对应的收费单，可能已作废，请返回列表重新选择。</p>
            <p style="margin-top:14px;"><a class="btn btn-ghost" href="/fees.php">返回费用收缴</a></p>
        </div>
    </div>
    <?php
    render_footer();
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM rooms WHERE room_no = :room_no LIMIT 1');
$stmt->execute([':room_no' => $fee['room_no']]);
$room = $stmt->fetch();

$stmt = $pdo->prepare('SELECT bill_no, fee_type, period, amount, paid_amount, discount_amount, status FROM fees WHERE room_no = :room_no ORDER BY period DESC LIMIT 6');
$stmt->execute([':room_no' => $fee['room_no']]);
$siblings = $stmt->fetchAll();

$feeStatus = fee_status_of($fee);
$feeOutstanding = fee_outstanding($fee);

$overdueDays = 0;
if ($feeOutstanding > 0 && $fee['status'] !== '已作废' && $fee['due_date'] !== '') {
    $due = strtotime($fee['due_date']);
    if ($due !== false && $due < time()) {
        $overdueDays = (int)floor((time() - $due) / 86400);
    }
}

render_header('收费单详情', 'fees');
?>
<div class="detail-head">
    <div>
        <h2 class="detail-title"><?= e($fee['bill_no']) ?></h2>
        <p class="detail-sub"><?= e($fee['room_no']) ?> · <?= e($fee['fee_type']) ?> · 账期 <?= e($fee['period']) ?></p>
    </div>
    <div class="page-head-side">
        <span class="badge <?= e(status_class($feeStatus)) ?>"><?= e($feeStatus) ?></span>
        <a class="btn btn-ghost btn-sm" href="/fees.php">返回列表</a>
    </div>
</div>

<div class="grid grid-4" style="margin-bottom:18px;">
    <div class="stat">
        <p class="stat-label">应收金额</p>
        <p class="stat-value"><?= e(money($fee['amount'])) ?><span class="unit">元</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">已收金额</p>
        <p class="stat-value"><?= e(money($fee['paid_amount'])) ?><span class="unit">元</span></p>
        <p class="stat-foot"><?= $fee['paid_at'] !== '' ? '最近缴费 ' . e($fee['paid_at']) : '尚未登记到账' ?></p>
    </div>
    <div class="stat">
        <p class="stat-label">已减免</p>
        <p class="stat-value"><?= e(money($fee['discount_amount'])) ?><span class="unit">元</span></p>
        <p class="stat-foot">发票号 <?= $fee['invoice_no'] !== '' ? e($fee['invoice_no']) : '—' ?></p>
    </div>
    <div class="stat">
        <p class="stat-label">逾期天数</p>
        <p class="stat-value"><?= $overdueDays ?><span class="unit">天</span></p>
        <p class="stat-foot">应缴日期 <?= e($fee['due_date']) ?> · 未收 <?= e(money($feeOutstanding)) ?> 元</p>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head"><h2>单据信息</h2></div>
        <div class="card-body">
            <dl class="detail-list">
                <div class="dl-row"><dt>收费单号</dt><dd><?= e($fee['bill_no']) ?></dd></div>
                <div class="dl-row"><dt>房号</dt><dd><?= e($fee['room_no']) ?></dd></div>
                <div class="dl-row"><dt>费用类型</dt><dd><?= e($fee['fee_type']) ?></dd></div>
                <div class="dl-row"><dt>账期</dt><dd><?= e($fee['period']) ?></dd></div>
                <div class="dl-row"><dt>应收金额</dt><dd><?= e(money($fee['amount'])) ?> 元</dd></div>
                <div class="dl-row"><dt>应缴日期</dt><dd><?= e($fee['due_date']) ?></dd></div>
                <div class="dl-row"><dt>缴费时间</dt><dd><?= $fee['paid_at'] !== '' ? e($fee['paid_at']) : '—' ?></dd></div>
                <div class="dl-row"><dt>出单时间</dt><dd><?= e($fee['created_at']) ?></dd></div>
            </dl>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>房屋与业主</h2><a class="card-sub" href="/room_detail.php?id=<?= (int)($room['id'] ?? 0) ?>">房屋档案</a></div>
        <div class="card-body">
            <?php if ($room): ?>
            <dl class="detail-list">
                <div class="dl-row"><dt>楼栋</dt><dd><?= e($room['building']) ?> <?= (int)$room['floor'] ?> 层</dd></div>
                <div class="dl-row"><dt>户型</dt><dd><?= e($room['layout']) ?></dd></div>
                <div class="dl-row"><dt>建筑面积</dt><dd><?= e(area_text($room['area'])) ?> ㎡</dd></div>
                <div class="dl-row"><dt>入住状态</dt><dd><?= e($room['occupancy']) ?></dd></div>
                <div class="dl-row"><dt>业主</dt><dd><?= e($room['owner_name']) ?></dd></div>
                <div class="dl-row"><dt>联系电话</dt><dd><?= e($room['owner_phone']) ?></dd></div>
            </dl>
            <?php else: ?>
            <p class="form-note">该房号未建立房屋档案，请核对收费单来源。</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card" style="margin-top:18px;">
    <div class="card-head"><h2>同房号历史收费</h2></div>
    <div class="card-body">
        <div class="table-wrap" style="box-shadow:none;">
            <table class="data">
                <thead>
                    <tr><th>收费单号</th><th>费用类型</th><th>账期</th><th class="num">应收（元）</th><th class="num">已收（元）</th><th class="num">减免（元）</th><th>状态</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($siblings as $row): ?>
                    <tr>
                        <td><?= e($row['bill_no']) ?></td>
                        <td><?= e($row['fee_type']) ?></td>
                        <td><?= e($row['period']) ?></td>
                        <td class="num"><?= e(money($row['amount'])) ?></td>
                        <td class="num"><?= e(money($row['paid_amount'])) ?></td>
                        <td class="num"><?= e(money($row['discount_amount'])) ?></td>
                        <td><span class="badge <?= e(status_class(fee_status_of($row))) ?>"><?= e(fee_status_of($row)) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="form-note" style="margin-top:12px;">需要收款、减免、开票或作废，请返回费用收缴列表在对应单据上操作。</p>
    </div>
</div>
<?php
render_footer();
