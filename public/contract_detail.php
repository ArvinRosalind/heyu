<?php
/**
 * 和裕物业服务平台 - 合同详情
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$id = (int)query_param('id', '0');

$stmt = $pdo->prepare('SELECT * FROM contracts WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$contract = $stmt->fetch();

if (!$contract) {
    http_response_code(404);
    render_header('合同不存在', 'contracts');
    ?>
    <div class="card">
        <div class="card-body">
            <p class="form-note">未找到对应的合同，可能已归档，请返回列表重新选择。</p>
            <p style="margin-top:14px;"><a class="btn btn-ghost" href="/contracts.php">返回合同管理</a></p>
        </div>
    </div>
    <?php
    render_footer();
    exit;
}

$contractStatus = contract_status_of((string)$contract['status'], (string)$contract['end_date']);

$startTs = strtotime($contract['start_date']);
$endTs = strtotime($contract['end_date']);
$days = ($startTs !== false && $endTs !== false) ? (int)floor(($endTs - $startTs) / 86400) : 0;
$remain = ($endTs !== false) ? (int)floor(($endTs - strtotime(date('Y-m-d'))) / 86400) : 0;
$monthly = $days > 0 ? (float)$contract['amount'] / max(1, (int)round($days / 30)) : 0.0;

$stmt = $pdo->prepare('SELECT contract_no, partner, amount, start_date FROM contracts WHERE owner_dept = :dept AND id <> :id ORDER BY start_date DESC LIMIT 5');
$stmt->execute([':dept' => $contract['owner_dept'], ':id' => (int)$contract['id']]);
$related = $stmt->fetchAll();

render_header('合同详情', 'contracts');
?>
<div class="detail-head">
    <div>
        <h2 class="detail-title"><?= e($contract['contract_no']) ?></h2>
        <p class="detail-sub"><?= e($contract['partner']) ?> · <?= e($contract['owner_dept']) ?></p>
    </div>
    <div class="page-head-side">
        <span class="badge <?= e(status_class($contractStatus)) ?>"><?= e($contractStatus) ?></span>
        <a class="btn btn-ghost btn-sm" href="/contracts.php">返回列表</a>
    </div>
</div>

<div class="grid grid-4" style="margin-bottom:18px;">
    <div class="stat">
        <p class="stat-label">合同金额</p>
        <p class="stat-value"><?= e(money($contract['amount'])) ?><span class="unit">元</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">合同期限</p>
        <p class="stat-value"><?= $days ?><span class="unit">天</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">月均服务费</p>
        <p class="stat-value"><?= e(money($monthly)) ?><span class="unit">元</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">剩余天数</p>
        <p class="stat-value"><?= $remain > 0 ? $remain : 0 ?><span class="unit">天</span></p>
        <p class="stat-foot"><?= $remain <= 0 ? '已到期，请办理续签或结算' : '到期前 60 天启动续签评估' ?></p>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head"><h2>合同要素</h2></div>
        <div class="card-body">
            <dl class="detail-list">
                <div class="dl-row"><dt>合同号</dt><dd><?= e($contract['contract_no']) ?></dd></div>
                <div class="dl-row"><dt>乙方单位</dt><dd><?= e($contract['partner']) ?></dd></div>
                <div class="dl-row"><dt>归口部门</dt><dd><?= e($contract['owner_dept']) ?></dd></div>
                <div class="dl-row"><dt>合同状态</dt><dd><?= e($contractStatus) ?>（按到期日实时计算）</dd></div>
                <div class="dl-row"><dt>起始日期</dt><dd><?= e(cn_date($contract['start_date'])) ?></dd></div>
                <div class="dl-row"><dt>终止日期</dt><dd><?= e(cn_date($contract['end_date'])) ?></dd></div>
                <div class="dl-row dl-full"><dt>服务内容</dt><dd><?= e($contract['service_scope']) ?></dd></div>
            </dl>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>履约提示</h2></div>
        <div class="card-body">
            <ul class="timeline">
                <li>
                    <span class="tl-time"><?= e($contract['start_date']) ?></span>
                    <span class="tl-title">合同生效</span>
                    乙方按服务内容进场，归口部门完成首次履约检查。
                </li>
                <li>
                    <span class="tl-time">每月 25 日</span>
                    <span class="tl-title">月度考核</span>
                    按服务标准评分，评分结果作为季度结算依据。
                </li>
                <li>
                    <span class="tl-time"><?= e($contract['end_date']) ?></span>
                    <span class="tl-title">合同到期</span>
                    提前 60 天完成续签评估，未续签的办理退场与资料移交。
                </li>
            </ul>
            <p class="form-note" style="margin-top:12px;">合同金额为含税总价，付款方式按季度结算，需附服务考核表与发票。</p>
        </div>
    </div>
</div>

<div class="card" style="margin-top:18px;">
    <div class="card-head"><h2>同部门其他合同</h2></div>
    <div class="card-body">
        <div class="table-wrap" style="box-shadow:none;">
            <table class="data">
                <thead>
                    <tr><th>合同号</th><th>乙方单位</th><th>起始日期</th><th class="num">合同金额（元）</th></tr>
                </thead>
                <tbody>
                    <?php if (!$related): ?>
                    <tr><td colspan="4" class="table-empty">该部门暂无其他在册合同。</td></tr>
                    <?php endif; ?>
                    <?php foreach ($related as $row): ?>
                    <tr>
                        <td><?= e($row['contract_no']) ?></td>
                        <td><?= e($row['partner']) ?></td>
                        <td class="muted"><?= e($row['start_date']) ?></td>
                        <td class="num"><?= e(money($row['amount'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php
render_footer();
