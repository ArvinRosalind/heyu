<?php
/**
 * 和裕物业服务平台 - 费用收缴（列表 + 筛选 + 收款登记）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$notice = '';
$noticeError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $action = post_param('action');
    $feeId = (int)post_param('id', '0');

    $stmt = $pdo->prepare('SELECT * FROM fees WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $feeId]);
    $fee = $stmt->fetch();

    if (!$fee) {
        $noticeError = '未找到对应的收费单，请刷新后重试。';
    } elseif ($fee['status'] === '已作废') {
        $noticeError = '该收费单已作废，不能再办理收款或减免。';
    } elseif ($action === 'collect') {
        $amount = (float)post_param('amount', '0');
        $outstanding = fee_outstanding($fee);

        if ($amount <= 0) {
            $noticeError = '收款金额必须大于 0。';
        } elseif ($amount > $outstanding + 0.001) {
            $noticeError = '收款金额不能超过未收金额 ' . money($outstanding) . ' 元。';
        } else {
            $paid = round((float)$fee['paid_amount'] + $amount, 2);
            $newStatus = fee_status_of(['amount' => $fee['amount'], 'paid_amount' => $paid, 'discount_amount' => $fee['discount_amount'], 'status' => $fee['status']]);
            $stmt = $pdo->prepare('UPDATE fees SET paid_amount = :paid, status = :status, paid_at = :paid_at WHERE id = :id');
            $stmt->execute([
                ':paid' => $paid,
                ':status' => $newStatus,
                ':paid_at' => date('Y-m-d H:i:s'),
                ':id' => $feeId,
            ]);
            $notice = '已登记收款 ' . money($amount) . ' 元，收费单 ' . $fee['bill_no'] . ' 当前状态为「' . $newStatus . '」。';
        }
    } elseif ($action === 'discount') {
        $amount = (float)post_param('amount', '0');
        $outstanding = fee_outstanding($fee);

        if ($amount <= 0) {
            $noticeError = '减免金额必须大于 0。';
        } elseif ($amount > $outstanding + 0.001) {
            $noticeError = '减免金额不能超过未收金额 ' . money($outstanding) . ' 元。';
        } else {
            $discount = round((float)$fee['discount_amount'] + $amount, 2);
            $newStatus = fee_status_of(['amount' => $fee['amount'], 'paid_amount' => $fee['paid_amount'], 'discount_amount' => $discount, 'status' => $fee['status']]);
            $stmt = $pdo->prepare('UPDATE fees SET discount_amount = :discount, status = :status WHERE id = :id');
            $stmt->execute([':discount' => $discount, ':status' => $newStatus, ':id' => $feeId]);
            $notice = '已登记减免 ' . money($amount) . ' 元，收费单 ' . $fee['bill_no'] . ' 当前状态为「' . $newStatus . '」。';
        }
    } elseif ($action === 'invoice') {
        $invoiceNo = post_param('invoice_no');

        if ($invoiceNo === '') {
            $noticeError = '请填写发票号码。';
        } elseif (mb_strlen($invoiceNo) > 40) {
            $noticeError = '发票号码不得超过 40 个字符。';
        } else {
            $stmt = $pdo->prepare('UPDATE fees SET invoice_no = :invoice_no WHERE id = :id');
            $stmt->execute([':invoice_no' => $invoiceNo, ':id' => $feeId]);
            $notice = '收费单 ' . $fee['bill_no'] . ' 已登记发票号 ' . $invoiceNo . '。';
        }
    } elseif ($action === 'void') {
        if ((float)$fee['paid_amount'] > 0) {
            $noticeError = '已有收款记录的单据不能作废，请先办理退款冲账。';
        } else {
            $stmt = $pdo->prepare("UPDATE fees SET status = '已作废' WHERE id = :id");
            $stmt->execute([':id' => $feeId]);
            $notice = '收费单 ' . $fee['bill_no'] . ' 已作废，不再计入应收与欠费。';
        }
    } else {
        $noticeError = '未识别的操作。';
    }
}

$keyword = query_param('keyword');
$roomNo = query_param('room_no');
$feeType = query_param('fee_type');
$status = query_param('status');
$period = query_param('period');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(bill_no LIKE :kw OR room_no LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($roomNo !== '') {
    $where[] = 'room_no = :room_no';
    $params[':room_no'] = $roomNo;
}
if ($feeType !== '') {
    $where[] = 'fee_type = :fee_type';
    $params[':fee_type'] = $feeType;
}
if ($status !== '') {
    $where[] = 'status = :status';
    $params[':status'] = $status;
}
if ($period !== '') {
    $where[] = 'period = :period';
    $params[':period'] = $period;
}

$sql = 'SELECT * FROM fees';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY period DESC, id DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$sumAmount = 0.0;
$sumPaid = 0.0;
$sumDiscount = 0.0;
$sumOutstanding = 0.0;
foreach ($rows as $row) {
    if ($row['status'] === '已作废') {
        continue;
    }
    $sumAmount += (float)$row['amount'];
    $sumPaid += (float)$row['paid_amount'];
    $sumDiscount += (float)$row['discount_amount'];
    $sumOutstanding += fee_outstanding($row);
}

$feeTypes = db_column($pdo, 'SELECT DISTINCT fee_type FROM fees ORDER BY fee_type');
$periods = db_column($pdo, 'SELECT DISTINCT period FROM fees ORDER BY period DESC');
$statusOptions = ['已缴', '未缴', '部分缴', '已减免', '已作废'];
$roomOptions = db_column($pdo, 'SELECT room_no FROM rooms ORDER BY room_no');

render_header('费用收缴', 'fees');
?>
<?php if ($notice !== ''): ?>
<div class="notice"><?= e($notice) ?></div>
<?php endif; ?>
<?php if ($noticeError !== ''): ?>
<div class="notice notice-error"><?= e($noticeError) ?></div>
<?php endif; ?>

<div class="grid grid-4" style="margin-bottom:18px;">
    <div class="stat">
        <p class="stat-label">筛选结果 · 收费单</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">张</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">应收金额</p>
        <p class="stat-value"><?= e(money($sumAmount)) ?><span class="unit">元</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">实收 / 减免</p>
        <p class="stat-value"><?= e(money($sumPaid)) ?><span class="unit">/ <?= e(money($sumDiscount)) ?> 元</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">未收金额</p>
        <p class="stat-value"><?= e(money($sumOutstanding)) ?><span class="unit">元</span></p>
    </div>
</div>

<form class="toolbar" method="get" action="/fees.php">
    <div class="field field-wide">
        <label for="keyword">收费单号 / 房号</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 SF-2026-0318">
    </div>
    <div class="field">
        <label for="room_no">房号</label>
        <select id="room_no" name="room_no">
            <option value="">全部房号</option>
            <?php foreach ($roomOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $roomNo === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="fee_type">费用类型</label>
        <select id="fee_type" name="fee_type">
            <option value="">全部类型</option>
            <?php foreach ($feeTypes as $item): ?>
            <option value="<?= e($item) ?>"<?= $feeType === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="period">账期</label>
        <select id="period" name="period">
            <option value="">全部账期</option>
            <?php foreach ($periods as $item): ?>
            <option value="<?= e($item) ?>"<?= $period === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="status">缴费状态</label>
        <select id="status" name="status">
            <option value="">全部状态</option>
            <?php foreach ($statusOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $status === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn">筛选</button>
    <a class="btn btn-ghost" href="/fees.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>收费单号</th>
                <th>房号</th>
                <th>费用类型</th>
                <th>账期</th>
                <th class="num">应收（元）</th>
                <th class="num">已收（元）</th>
                <th class="num">减免（元）</th>
                <th>缴费状态</th>
                <th>应缴日期</th>
                <th>发票号</th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr><td colspan="11" class="table-empty">未找到符合条件的收费单，请调整筛选条件。</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <?php
            $rowStatus = fee_status_of($row);
            $outstanding = fee_outstanding($row);
            $canOperate = $rowStatus !== '已作废';
            $canInvoice = $rowStatus === '已缴';
            $canVoid = $canOperate && (float)$row['paid_amount'] <= 0 && (float)$row['discount_amount'] <= 0;
            ?>
            <tr>
                <td><strong><?= e($row['bill_no']) ?></strong></td>
                <td><?= e($row['room_no']) ?></td>
                <td><?= e($row['fee_type']) ?></td>
                <td><?= e($row['period']) ?></td>
                <td class="num"><?= e(money($row['amount'])) ?></td>
                <td class="num"><?= e(money($row['paid_amount'])) ?></td>
                <td class="num"><?= e(money($row['discount_amount'])) ?></td>
                <td><span class="badge <?= e(status_class($rowStatus)) ?>"><?= e($rowStatus) ?></span></td>
                <td class="muted"><?= e($row['due_date']) ?></td>
                <td class="muted"><?= $row['invoice_no'] !== '' ? e($row['invoice_no']) : '—' ?></td>
                <td>
                    <div class="row-ops">
                        <a class="btn btn-ghost btn-sm" href="/fee_detail.php?id=<?= (int)$row['id'] ?>">查看</a>
                        <?php if ($canOperate && $outstanding > 0): ?>
                        <details class="op-details">
                            <summary class="btn btn-ghost btn-sm">收款</summary>
                            <form class="op-form" method="post" action="/fees.php">
                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="collect">
                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                <label>未收 <?= e(money($outstanding)) ?> 元</label>
                                <input type="number" name="amount" step="0.01" min="0.01" max="<?= e(number_format($outstanding, 2, '.', '')) ?>" value="<?= e(number_format($outstanding, 2, '.', '')) ?>" required>
                                <button type="submit" class="btn btn-sm">确认收款</button>
                            </form>
                        </details>
                        <details class="op-details">
                            <summary class="btn btn-ghost btn-sm">减免</summary>
                            <form class="op-form" method="post" action="/fees.php">
                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="discount">
                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                <label>未收 <?= e(money($outstanding)) ?> 元</label>
                                <input type="number" name="amount" step="0.01" min="0.01" max="<?= e(number_format($outstanding, 2, '.', '')) ?>" required>
                                <button type="submit" class="btn btn-sm">登记减免</button>
                            </form>
                        </details>
                        <?php endif; ?>
                        <?php if ($canInvoice): ?>
                        <details class="op-details">
                            <summary class="btn btn-ghost btn-sm">开票</summary>
                            <form class="op-form" method="post" action="/fees.php">
                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="invoice">
                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                <label>发票号码</label>
                                <input type="text" name="invoice_no" maxlength="40" value="<?= e((string)$row['invoice_no']) ?>" required>
                                <button type="submit" class="btn btn-sm">登记发票</button>
                            </form>
                        </details>
                        <?php endif; ?>
                        <?php if ($canVoid): ?>
                        <details class="op-details">
                            <summary class="btn btn-ghost btn-sm">作废</summary>
                            <form class="op-form" method="post" action="/fees.php">
                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="void">
                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                <p class="form-note">作废后不计入应收与欠费，操作不可撤销。</p>
                                <button type="submit" class="btn btn-sm">确认作废</button>
                            </form>
                        </details>
                        <?php endif; ?>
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
            应收金额为收费单出单金额；实收金额与减免金额分别登记，欠费 = 应收 - 实收 - 减免。
            「部分缴」单据按实际到账金额计入实收，剩余部分才计入欠费；已作废单据不参与任何汇总。
            物业费按建筑面积 × 3.00 元/㎡·月计算，金额保留两位小数。
        </p>
    </div>
</div>
<?php
render_footer();
