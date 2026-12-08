<?php
/**
 * 和裕物业服务平台 - 合同管理（列表 + 续签 / 终止）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$notice = '';
$noticeError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $action = post_param('action');
    $contractId = (int)post_param('id', '0');

    $stmt = $pdo->prepare('SELECT * FROM contracts WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $contractId]);
    $contract = $stmt->fetch();

    if (!$contract) {
        $noticeError = '未找到对应的合同，请刷新后重试。';
    } elseif ($contract['status'] === '已终止') {
        $noticeError = '该合同已终止，不能再办理续签或终止。';
    } elseif ($action === 'renew') {
        $newEnd = post_param('end_date');
        $newAmount = post_param('amount');

        $endTs = $newEnd !== '' ? strtotime($newEnd) : false;
        $startTs = strtotime((string)$contract['start_date']);

        if ($endTs === false) {
            $noticeError = '请填写续签后的合同到期日。';
        } elseif ($startTs !== false && $endTs <= $startTs) {
            $noticeError = '续签到期日必须晚于合同起始日。';
        } else {
            $amount = $newAmount !== '' ? (float)$newAmount : (float)$contract['amount'];
            if ($amount <= 0) {
                $noticeError = '合同金额必须大于 0。';
            } else {
                $stmt = $pdo->prepare('UPDATE contracts SET end_date = :end_date, amount = :amount, status = :status WHERE id = :id');
                $stmt->execute([
                    ':end_date' => date('Y-m-d', $endTs),
                    ':amount' => round($amount, 2),
                    ':status' => '履行中',
                    ':id' => $contractId,
                ]);
                $notice = '合同 ' . $contract['contract_no'] . ' 已续签至 ' . date('Y-m-d', $endTs) . '。';
            }
        }
    } elseif ($action === 'terminate') {
        $stmt = $pdo->prepare("UPDATE contracts SET status = '已终止' WHERE id = :id");
        $stmt->execute([':id' => $contractId]);
        $notice = '合同 ' . $contract['contract_no'] . ' 已办理终止，后续不再进入到期提醒。';
    } else {
        $noticeError = '未识别的操作。';
    }
}

$keyword = query_param('keyword');
$dept = query_param('dept');
$status = query_param('status');
$year = query_param('year');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(contract_no LIKE :kw OR partner LIKE :kw OR service_scope LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($dept !== '') {
    $where[] = 'owner_dept = :dept';
    $params[':dept'] = $dept;
}
if ($year !== '') {
    $where[] = 'start_date LIKE :year';
    $params[':year'] = $year . '%';
}

$sql = 'SELECT * FROM contracts';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY start_date DESC, id DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// 状态按到期日实时计算，筛选在内存中完成，保证「已到期 / 即将到期」永远筛得出数据。
$today = date('Y-m-d');
$filtered = [];
foreach ($rows as $row) {
    $computed = contract_status_of((string)$row['status'], (string)$row['end_date'], $today);
    $row['computed_status'] = $computed;
    if ($status !== '' && $computed !== $status) {
        continue;
    }
    $filtered[] = $row;
}
$rows = $filtered;

$sumAmount = 0.0;
$soonCount = 0;
$expiredCount = 0;
foreach ($rows as $row) {
    $sumAmount += (float)$row['amount'];
    if ($row['computed_status'] === '即将到期') {
        $soonCount++;
    } elseif ($row['computed_status'] === '已到期') {
        $expiredCount++;
    }
}

$depts = db_column($pdo, 'SELECT DISTINCT owner_dept FROM contracts ORDER BY owner_dept');
$statusOptions = ['履行中', '即将到期', '已到期', '已终止'];
$years = ['2025', '2026', '2027'];

render_header('合同管理', 'contracts');
?>
<?php if ($notice !== ''): ?>
<div class="notice"><?= e($notice) ?></div>
<?php endif; ?>
<?php if ($noticeError !== ''): ?>
<div class="notice notice-error"><?= e($noticeError) ?></div>
<?php endif; ?>

<div class="grid grid-4" style="margin-bottom:18px;">
    <div class="stat">
        <p class="stat-label">筛选结果 · 合同份数</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">份</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">合同金额合计</p>
        <p class="stat-value"><?= e(money($sumAmount)) ?><span class="unit">元</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">60 天内到期</p>
        <p class="stat-value"><?= $soonCount ?><span class="unit">份</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">已到期未续签</p>
        <p class="stat-value"><?= $expiredCount ?><span class="unit">份</span></p>
    </div>
</div>

<form class="toolbar" method="get" action="/contracts.php">
    <div class="field field-wide">
        <label for="keyword">合同号 / 乙方单位 / 服务内容</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 电梯 或 HT-2025-1118">
    </div>
    <div class="field">
        <label for="dept">归口部门</label>
        <select id="dept" name="dept">
            <option value="">全部部门</option>
            <?php foreach ($depts as $item): ?>
            <option value="<?= e($item) ?>"<?= $dept === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="status">合同状态</label>
        <select id="status" name="status">
            <option value="">全部状态</option>
            <?php foreach ($statusOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $status === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="year">起始年度</label>
        <select id="year" name="year">
            <option value="">全部年度</option>
            <?php foreach ($years as $item): ?>
            <option value="<?= e($item) ?>"<?= $year === $item ? ' selected' : '' ?>><?= e($item) ?> 年</option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn">筛选</button>
    <a class="btn btn-ghost" href="/contracts.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>合同号</th>
                <th>乙方单位</th>
                <th>服务内容</th>
                <th>起止日期</th>
                <th class="num">合同金额（元）</th>
                <th>归口部门</th>
                <th>状态</th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr><td colspan="8" class="table-empty">未找到符合条件的合同，请调整筛选条件。</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <?php $cStatus = $row['computed_status']; ?>
            <tr>
                <td><strong><?= e($row['contract_no']) ?></strong></td>
                <td><?= e($row['partner']) ?></td>
                <td class="muted"><?= e($row['service_scope']) ?></td>
                <td class="muted"><?= e($row['start_date']) ?> 至 <?= e($row['end_date']) ?></td>
                <td class="num"><?= e(money($row['amount'])) ?></td>
                <td><?= e($row['owner_dept']) ?></td>
                <td><span class="badge <?= e(status_class($cStatus)) ?>"><?= e($cStatus) ?></span></td>
                <td>
                    <div class="row-ops">
                        <a class="btn btn-ghost btn-sm" href="/contract_detail.php?id=<?= (int)$row['id'] ?>">查看</a>
                        <?php if ($cStatus !== '已终止'): ?>
                        <details class="op-details">
                            <summary class="btn btn-ghost btn-sm">续签</summary>
                            <form class="op-form" method="post" action="/contracts.php">
                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="renew">
                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                <label>续签到期日</label>
                                <input type="date" name="end_date" value="<?= e(date('Y-m-d', strtotime((string)$row['end_date'] . ' +1 year'))) ?>" required>
                                <label>续签金额（元）</label>
                                <input type="number" name="amount" step="0.01" min="0.01" value="<?= e(number_format((float)$row['amount'], 2, '.', '')) ?>" required>
                                <button type="submit" class="btn btn-sm">保存续签</button>
                            </form>
                        </details>
                        <details class="op-details">
                            <summary class="btn btn-ghost btn-sm">终止</summary>
                            <form class="op-form" method="post" action="/contracts.php">
                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="terminate">
                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                <p class="form-note">终止后合同保留在册，但不再进入到期提醒。</p>
                                <button type="submit" class="btn btn-sm">确认终止</button>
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
    <div class="card-head"><h2>合同口径</h2></div>
    <div class="card-body">
        <p class="form-note">
            合同状态由到期日实时计算：终止日期早于今天为「已到期」，60 天内到期为「即将到期」，其余为「履行中」；人工终止后固定为「已终止」。
            到期前 60 天进入续签评估，续签时同步更新到期日与合同金额。
        </p>
    </div>
</div>
<?php
render_footer();
