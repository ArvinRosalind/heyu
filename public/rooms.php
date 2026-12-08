<?php
/**
 * 和裕物业服务平台 - 房屋档案（列表 + 筛选）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$keyword = query_param('keyword');
$building = query_param('building');
$occupancy = query_param('occupancy');
$layout = query_param('layout');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(room_no LIKE :kw OR owner_name LIKE :kw OR owner_phone LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($building !== '') {
    $where[] = 'building = :building';
    $params[':building'] = $building;
}
if ($occupancy !== '') {
    $where[] = 'occupancy = :occupancy';
    $params[':occupancy'] = $occupancy;
}
if ($layout !== '') {
    $where[] = 'layout = :layout';
    $params[':layout'] = $layout;
}

$sql = 'SELECT * FROM rooms';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY building ASC, floor ASC, room_no ASC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$totalArea = 0.0;
foreach ($rows as $row) {
    $totalArea += (float)$row['area'];
}

$buildings = db_column($pdo, 'SELECT DISTINCT building FROM rooms ORDER BY building');
$layouts = db_column($pdo, 'SELECT DISTINCT layout FROM rooms ORDER BY layout');
$occupancyOptions = ['已入住', '空置', '装修中'];

render_header('房屋档案', 'rooms');
?>
<div class="grid grid-3" style="margin-bottom:18px;">
    <div class="stat">
        <p class="stat-label">筛选结果 · 房屋套数</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">套</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">建筑面积合计</p>
        <p class="stat-value"><?= e(area_text($totalArea)) ?><span class="unit">㎡</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">平均单套面积</p>
        <p class="stat-value"><?= e(area_text(count($rows) > 0 ? $totalArea / count($rows) : 0)) ?><span class="unit">㎡</span></p>
    </div>
</div>

<form class="toolbar" method="get" action="/rooms.php">
    <div class="field field-wide">
        <label for="keyword">房号 / 业主 / 联系电话</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 A-0802 或 黄志强">
    </div>
    <div class="field">
        <label for="building">楼栋</label>
        <select id="building" name="building">
            <option value="">全部楼栋</option>
            <?php foreach ($buildings as $item): ?>
            <option value="<?= e($item) ?>"<?= $building === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="layout">户型</label>
        <select id="layout" name="layout">
            <option value="">全部户型</option>
            <?php foreach ($layouts as $item): ?>
            <option value="<?= e($item) ?>"<?= $layout === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="occupancy">入住状态</label>
        <select id="occupancy" name="occupancy">
            <option value="">全部状态</option>
            <?php foreach ($occupancyOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $occupancy === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn">筛选</button>
    <a class="btn btn-ghost" href="/rooms.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>房号</th>
                <th>楼栋</th>
                <th>楼层</th>
                <th class="num">建筑面积（㎡）</th>
                <th>户型</th>
                <th>业主</th>
                <th>联系电话</th>
                <th>入住状态</th>
                <th>接管日期</th>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr><td colspan="10" class="table-empty">未找到符合条件的房屋，请调整筛选条件。</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td><strong><?= e($row['room_no']) ?></strong></td>
                <td><?= e($row['building']) ?></td>
                <td><?= (int)$row['floor'] ?> 层</td>
                <td class="num"><?= e(area_text($row['area'])) ?></td>
                <td><?= e($row['layout']) ?></td>
                <td><?= e($row['owner_name']) ?></td>
                <td class="muted"><?= e($row['owner_phone']) ?></td>
                <td><span class="badge <?= e(status_class($row['occupancy'])) ?>"><?= e($row['occupancy']) ?></span></td>
                <td class="muted"><?= e($row['handover_date']) ?></td>
                <td><a class="btn btn-ghost btn-sm" href="/room_detail.php?id=<?= (int)$row['id'] ?>">查看</a></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php
render_footer();
