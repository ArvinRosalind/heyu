<?php
/**
 * 和裕物业服务平台 - 设备巡检（列表 + 录入 + 复检）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$notice = '';
$noticeError = '';
$resultOptions = ['正常', '异常', '待复检'];
$inspectorOptions = ['陈志豪', '李国栋', '黄建军', '林晓瑜'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $action = post_param('action');

    if ($action === 'create') {
        $deviceName = post_param('device_name');
        $location = post_param('location');
        $inspector = post_param('inspector');
        $inspectAt = post_param('inspect_at');
        $result = post_param('result');
        $remark = post_param('remark');

        if ($deviceName === '' || $location === '' || $inspector === '') {
            $noticeError = '请完整填写设备名称、安装位置与巡检人。';
        } elseif (!in_array($inspector, $inspectorOptions, true)) {
            $noticeError = '巡检人不在工程值班名单内，请重新选择。';
        } elseif (!in_array($result, $resultOptions, true)) {
            $noticeError = '巡检结果不在允许范围内。';
        } else {
            if ($inspectAt === '') {
                $inspectAt = date('Y-m-d H:i');
            }
            $inspectAt = str_replace('T', ' ', $inspectAt);
            if (strlen($inspectAt) === 16) {
                $inspectAt .= ':00';
            }

            $nextNo = 'XJ-' . date('Y') . '-' . str_pad((string)random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM inspections WHERE inspect_no = :no');
            $stmt->execute([':no' => $nextNo]);
            if ((int)$stmt->fetchColumn() > 0) {
                $nextNo = 'XJ-' . date('Y') . '-' . str_pad((string)random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
            }

            $stmt = $pdo->prepare('INSERT INTO inspections (inspect_no, device_name, location, inspector, inspect_at, result, remark) VALUES (:inspect_no, :device_name, :location, :inspector, :inspect_at, :result, :remark)');
            $stmt->execute([
                ':inspect_no' => $nextNo,
                ':device_name' => $deviceName,
                ':location' => $location,
                ':inspector' => $inspector,
                ':inspect_at' => $inspectAt,
                ':result' => $result,
                ':remark' => $remark,
            ]);
            $notice = '巡检记录已登记，单号 ' . $nextNo . '。';
        }
    } elseif ($action === 'recheck') {
        $inspectId = (int)post_param('id', '0');
        $recheckResult = post_param('recheck_result');
        $recheckRemark = post_param('recheck_remark');

        $stmt = $pdo->prepare('SELECT * FROM inspections WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $inspectId]);
        $inspection = $stmt->fetch();

        if (!$inspection) {
            $noticeError = '未找到对应的巡检记录，请刷新后重试。';
        } elseif ($inspection['result'] === '正常') {
            $noticeError = '该巡检记录结果正常，无需复检。';
        } elseif (!in_array($recheckResult, ['正常', '异常'], true)) {
            $noticeError = '请选择复检结果。';
        } else {
            $remark = trim((string)$inspection['remark']);
            $remark .= ($remark !== '' ? '；' : '') . date('Y-m-d') . ' 复检：' . ($recheckRemark !== '' ? $recheckRemark : '设备运行状态复核完成');
            $stmt = $pdo->prepare('UPDATE inspections SET result = :result, remark = :remark WHERE id = :id');
            $stmt->execute([':result' => $recheckResult, ':remark' => $remark, ':id' => $inspectId]);
            $notice = '巡检记录 ' . $inspection['inspect_no'] . ' 已完成复检，结果更新为「' . $recheckResult . '」。';
        }
    } else {
        $noticeError = '未识别的操作。';
    }
}

$keyword = query_param('keyword');
$device = query_param('device');
$inspector = query_param('inspector');
$result = query_param('result');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(inspect_no LIKE :kw OR device_name LIKE :kw OR location LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($device !== '') {
    $where[] = 'device_name = :device';
    $params[':device'] = $device;
}
if ($inspector !== '') {
    $where[] = 'inspector = :inspector';
    $params[':inspector'] = $inspector;
}
if ($result !== '') {
    $where[] = 'result = :result';
    $params[':result'] = $result;
}

$sql = 'SELECT * FROM inspections';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY inspect_at DESC, id DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$devices = db_column($pdo, 'SELECT DISTINCT device_name FROM inspections ORDER BY device_name');
$inspectors = db_column($pdo, 'SELECT DISTINCT inspector FROM inspections ORDER BY inspector');

$abnormalCount = 0;
foreach ($rows as $row) {
    if ($row['result'] !== '正常') {
        $abnormalCount++;
    }
}

render_header('设备巡检', 'inspections');
?>
<?php if ($notice !== ''): ?>
<div class="notice"><?= e($notice) ?></div>
<?php endif; ?>
<?php if ($noticeError !== ''): ?>
<div class="notice notice-error"><?= e($noticeError) ?></div>
<?php endif; ?>

<div class="grid grid-3" style="margin-bottom:18px;">
    <div class="stat">
        <p class="stat-label">筛选结果 · 巡检记录</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">条</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">非正常记录</p>
        <p class="stat-value"><?= $abnormalCount ?><span class="unit">条</span></p>
        <p class="stat-foot">含异常与待复检设备</p>
    </div>
    <div class="stat">
        <p class="stat-label">正常率</p>
        <p class="stat-value"><?= e(number_format(count($rows) > 0 ? (count($rows) - $abnormalCount) / count($rows) * 100 : 0, 1)) ?><span class="unit">%</span></p>
    </div>
</div>

<div class="grid grid-2" style="align-items:start;margin-bottom:18px;">
    <div class="card">
        <div class="card-head">
            <h2>登记巡检记录</h2>
            <span class="card-sub">异常设备 24 小时内报维保单位</span>
        </div>
        <div class="card-body">
            <form method="post" action="/inspections.php">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="create">
                <div class="form-grid">
                    <div class="field">
                        <label for="device_name">设备名称</label>
                        <input type="text" id="device_name" name="device_name" list="device_list" placeholder="如 消防水泵" required>
                        <datalist id="device_list">
                            <?php foreach ($devices as $item): ?>
                            <option value="<?= e($item) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                    <div class="field">
                        <label for="location">安装位置</label>
                        <input type="text" id="location" name="location" placeholder="如 地下泵房" required>
                    </div>
                    <div class="field">
                        <label for="inspector">巡检人</label>
                        <select id="inspector" name="inspector" required>
                            <option value="">请选择巡检人</option>
                            <?php foreach ($inspectorOptions as $item): ?>
                            <option value="<?= e($item) ?>"><?= e($item) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="inspect_at">巡检时间</label>
                        <input type="text" id="inspect_at" name="inspect_at" value="<?= e(date('Y-m-d H:i')) ?>" placeholder="YYYY-MM-DD HH:MM">
                    </div>
                    <div class="field">
                        <label for="result">巡检结果</label>
                        <select id="result" name="result" required>
                            <?php foreach ($resultOptions as $item): ?>
                            <option value="<?= e($item) ?>"><?= e($item) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field field-full">
                        <label for="remark">巡检记录</label>
                        <textarea id="remark" name="remark" rows="3" placeholder="记录设备运行参数、外观检查与处理情况"></textarea>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn">保存巡检记录</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>巡检周期说明</h2></div>
        <div class="card-body">
            <p class="form-note">
                电梯类设备半月一次，消防水泵与二次供水设备每月一次，配电房与发电机每季度一次。
                巡检结果为「异常」的记录须在 24 小时内报维保单位；「待复检」记录由工程管理部安排二次核查后归档。
                复检后在下方列表对应记录点击「复检」登记结果，系统会保留原记录并追加复检说明。
            </p>
        </div>
    </div>
</div>

<form class="toolbar" method="get" action="/inspections.php">
    <div class="field field-wide">
        <label for="keyword">巡检单号 / 设备 / 位置</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 XJ-2026-0817 或 消防水泵">
    </div>
    <div class="field">
        <label for="device">设备</label>
        <select id="device" name="device">
            <option value="">全部设备</option>
            <?php foreach ($devices as $item): ?>
            <option value="<?= e($item) ?>"<?= $device === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="inspector">巡检人</label>
        <select id="inspector" name="inspector">
            <option value="">全部巡检人</option>
            <?php foreach ($inspectors as $item): ?>
            <option value="<?= e($item) ?>"<?= $inspector === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="result">巡检结果</label>
        <select id="result" name="result">
            <option value="">全部结果</option>
            <?php foreach ($resultOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $result === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn">筛选</button>
    <a class="btn btn-ghost" href="/inspections.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>巡检单号</th>
                <th>设备名称</th>
                <th>安装位置</th>
                <th>巡检人</th>
                <th>巡检时间</th>
                <th>巡检结果</th>
                <th>巡检记录</th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr><td colspan="8" class="table-empty">未找到符合条件的巡检记录，请调整筛选条件。</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td><strong><?= e($row['inspect_no']) ?></strong></td>
                <td><?= e($row['device_name']) ?></td>
                <td><?= e($row['location']) ?></td>
                <td><?= e($row['inspector']) ?></td>
                <td class="muted"><?= e($row['inspect_at']) ?></td>
                <td><span class="badge <?= e(status_class($row['result'])) ?>"><?= e($row['result']) ?></span></td>
                <td class="muted"><?= e($row['remark']) ?></td>
                <td>
                    <?php if ($row['result'] !== '正常'): ?>
                    <div class="row-ops">
                        <details class="op-details">
                            <summary class="btn btn-ghost btn-sm">复检</summary>
                            <form class="op-form" method="post" action="/inspections.php">
                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="recheck">
                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                <label>复检结果</label>
                                <select name="recheck_result" required>
                                    <option value="正常">正常</option>
                                    <option value="异常">异常</option>
                                </select>
                                <label>复检说明</label>
                                <input type="text" name="recheck_remark" placeholder="如 轴承拆检完成，异响消除">
                                <button type="submit" class="btn btn-sm">保存复检</button>
                            </form>
                        </details>
                    </div>
                    <?php else: ?>
                    <span class="muted">—</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php
render_footer();
