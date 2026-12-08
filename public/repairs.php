<?php
/**
 * 和裕物业服务平台 - 报修工单（列表 + 新建）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$notice = '';
$noticeError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $roomNo = post_param('room_no');
    $repairType = post_param('repair_type');
    $handler = post_param('handler');
    $description = post_param('description');
    $acceptedAt = post_param('accepted_at');

    $repairTypes = ['水电维修', '门窗维修', '空调维修', '公共设施', '装修配合', '其他'];
    $handlers = ['陈志豪', '李国栋', '黄建军', '林晓瑜'];

    if ($roomNo === '' || $repairType === '' || $handler === '' || $description === '') {
        $noticeError = '请完整填写房号、报修类型、处理人与报修内容。';
    } elseif (!in_array($repairType, $repairTypes, true)) {
        $noticeError = '报修类型不在受理范围内，请重新选择。';
    } elseif (!in_array($handler, $handlers, true)) {
        $noticeError = '处理人不在工程值班名单内，请重新选择。';
    } else {
        $stmt = $pdo->prepare('SELECT id, handover_date FROM rooms WHERE room_no = :room_no LIMIT 1');
        $stmt->execute([':room_no' => $roomNo]);
        $roomRow = $stmt->fetch();

        if (!$roomRow) {
            $noticeError = '房号不存在，请先在房屋档案中确认。';
        } else {
            if ($acceptedAt === '') {
                $acceptedAt = date('Y-m-d H:i');
            }
            $acceptedAt = str_replace('T', ' ', $acceptedAt);
            if (strlen($acceptedAt) === 16) {
                $acceptedAt .= ':00';
            }

            // 受理时间不得早于房屋接管日期，避免出现「房子还没接管就先报修」。
            if (strtotime($acceptedAt) !== false && strtotime($acceptedAt) < strtotime((string)$roomRow['handover_date'])) {
                $noticeError = '受理时间不能早于该房屋接管日期（' . $roomRow['handover_date'] . '）。';
            } else {
                $nextNo = 'BX-' . date('Y') . '-' . str_pad((string)random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM work_orders WHERE order_no = :no');
                $stmt->execute([':no' => $nextNo]);
                if ((int)$stmt->fetchColumn() > 0) {
                    $nextNo = 'BX-' . date('Y') . '-' . str_pad((string)random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
                }

                $stmt = $pdo->prepare('INSERT INTO work_orders (order_no, room_no, repair_type, accepted_at, handler, status, description, created_at) VALUES (:order_no, :room_no, :repair_type, :accepted_at, :handler, :status, :description, :created_at)');
                $stmt->execute([
                    ':order_no' => $nextNo,
                    ':room_no' => $roomNo,
                    ':repair_type' => $repairType,
                    ':accepted_at' => $acceptedAt,
                    ':handler' => $handler,
                    ':status' => '待受理',
                    ':description' => $description,
                    ':created_at' => date('Y-m-d H:i:s'),
                ]);

                $notice = '报修工单已受理，工单号 ' . $nextNo . '，已进入派单队列。';
            }
        }
    }
}

$keyword = query_param('keyword');
$roomNoFilter = query_param('room_no');
$repairType = query_param('repair_type');
$status = query_param('status');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(order_no LIKE :kw OR description LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($roomNoFilter !== '') {
    $where[] = 'room_no = :room_no';
    $params[':room_no'] = $roomNoFilter;
}
if ($repairType !== '') {
    $where[] = 'repair_type = :repair_type';
    $params[':repair_type'] = $repairType;
}
if ($status !== '') {
    $where[] = 'status = :status';
    $params[':status'] = $status;
}

$sql = 'SELECT * FROM work_orders';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY accepted_at DESC, id DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$roomOptions = db_column($pdo, 'SELECT room_no FROM rooms ORDER BY room_no');
$typeOptions = ['水电维修', '门窗维修', '空调维修', '公共设施', '装修配合', '其他'];
$statusOptions = ['待受理', '处理中', '已完成', '已回访'];
$handlerOptions = ['陈志豪', '李国栋', '黄建军', '林晓瑜'];

render_header('报修工单', 'repairs');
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
            <h2>受理新报修</h2>
            <span class="card-sub">受理后 2 小时内派单</span>
        </div>
        <div class="card-body">
            <form method="post" action="/repairs.php">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <div class="form-grid">
                    <div class="field">
                        <label for="room_no">报修房号</label>
                        <select id="room_no" name="room_no" required>
                            <option value="">请选择房号</option>
                            <?php foreach ($roomOptions as $item): ?>
                            <option value="<?= e($item) ?>"><?= e($item) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="repair_type">报修类型</label>
                        <select id="repair_type" name="repair_type" required>
                            <option value="">请选择类型</option>
                            <?php foreach ($typeOptions as $item): ?>
                            <option value="<?= e($item) ?>"><?= e($item) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="handler">处理人</label>
                        <select id="handler" name="handler" required>
                            <option value="">请选择处理人</option>
                            <?php foreach ($handlerOptions as $item): ?>
                            <option value="<?= e($item) ?>"><?= e($item) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="accepted_at">受理时间</label>
                        <input type="text" id="accepted_at" name="accepted_at" value="<?= e(date('Y-m-d H:i')) ?>" placeholder="YYYY-MM-DD HH:MM">
                    </div>
                    <div class="field field-full">
                        <label for="description">报修内容</label>
                        <textarea id="description" name="description" rows="3" placeholder="请描述故障位置与现象，便于工程师携带配件上门"></textarea>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn">提交受理</button>
                    <a class="btn btn-ghost" href="/repairs.php">清空</a>
                </div>
                <p class="form-note" style="margin-top:10px;">工单号由系统生成，受理后可在下方列表跟踪处理进度。</p>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>受理说明</h2></div>
        <div class="card-body">
            <ul class="timeline">
                <li>
                    <span class="tl-time">第一步</span>
                    <span class="tl-title">登记报修</span>
                    客服核对房号与业主信息，记录故障描述与联系方式。
                </li>
                <li>
                    <span class="tl-time">第二步</span>
                    <span class="tl-title">派单处理</span>
                    按报修类型指派工程值班人员，紧急水电故障 30 分钟内到场。
                </li>
                <li>
                    <span class="tl-time">第三步</span>
                    <span class="tl-title">完工回访</span>
                    完工后 48 小时内由客服电话回访，确认处理结果与满意度。
                </li>
            </ul>
            <p class="form-note" style="margin-top:14px;">涉及公共设施或装修配合的工单，请同步知会工程管理部与秩序维护部。</p>
        </div>
    </div>
</div>

<form class="toolbar" method="get" action="/repairs.php">
    <div class="field field-wide">
        <label for="keyword">工单号 / 报修内容</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 BX-2026-0718">
    </div>
    <div class="field">
        <label for="filter_room">房号</label>
        <select id="filter_room" name="room_no">
            <option value="">全部房号</option>
            <?php foreach ($roomOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $roomNoFilter === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="filter_type">报修类型</label>
        <select id="filter_type" name="repair_type">
            <option value="">全部类型</option>
            <?php foreach ($typeOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $repairType === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="filter_status">工单状态</label>
        <select id="filter_status" name="status">
            <option value="">全部状态</option>
            <?php foreach ($statusOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $status === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn">筛选</button>
    <a class="btn btn-ghost" href="/repairs.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>工单号</th>
                <th>房号</th>
                <th>报修类型</th>
                <th>受理时间</th>
                <th>处理人</th>
                <th>状态</th>
                <th>报修内容</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr><td colspan="7" class="table-empty">未找到符合条件的工单，请调整筛选条件。</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td><strong><?= e($row['order_no']) ?></strong></td>
                <td><?= e($row['room_no']) ?></td>
                <td><?= e($row['repair_type']) ?></td>
                <td class="muted"><?= e($row['accepted_at']) ?></td>
                <td><?= e($row['handler']) ?></td>
                <td><span class="badge <?= e(status_class($row['status'])) ?>"><?= e($row['status']) ?></span></td>
                <td class="muted"><?= e($row['description']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php
render_footer();
