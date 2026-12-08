<?php
/**
 * 和裕物业服务平台 - 数据库连接与初始化
 *
 * 首次访问时自动创建 SQLite 数据库、业务表及初始数据。
 */

declare(strict_types=1);

/**
 * 获取全局 PDO 连接（单例）。
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $needInit = !file_exists(DB_PATH) || filesize(DB_PATH) === 0;

    $pdo = new PDO('sqlite:' . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');

    if ($needInit) {
        db_create_schema($pdo);
        db_seed_data($pdo);
    } else {
        $check = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'users'");
        $check->execute();
        if (!$check->fetch()) {
            db_create_schema($pdo);
            db_seed_data($pdo);
        } else {
            db_upgrade_schema($pdo);
        }
    }

    return $pdo;
}

/**
 * 建表。
 */
function db_create_schema(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password TEXT NOT NULL,
            display_name TEXT NOT NULL,
            role TEXT NOT NULL,
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS rooms (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            room_no TEXT NOT NULL UNIQUE,
            building TEXT NOT NULL,
            floor INTEGER NOT NULL,
            area REAL NOT NULL DEFAULT 0,
            layout TEXT NOT NULL,
            owner_name TEXT NOT NULL,
            owner_phone TEXT NOT NULL,
            occupancy TEXT NOT NULL,
            handover_date TEXT NOT NULL,
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS fees (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            bill_no TEXT NOT NULL UNIQUE,
            room_no TEXT NOT NULL,
            fee_type TEXT NOT NULL,
            period TEXT NOT NULL,
            amount REAL NOT NULL DEFAULT 0,
            paid_amount REAL NOT NULL DEFAULT 0,
            discount_amount REAL NOT NULL DEFAULT 0,
            status TEXT NOT NULL,
            invoice_no TEXT NOT NULL DEFAULT '',
            paid_at TEXT NOT NULL DEFAULT '',
            due_date TEXT NOT NULL,
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS work_orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_no TEXT NOT NULL UNIQUE,
            room_no TEXT NOT NULL,
            repair_type TEXT NOT NULL,
            accepted_at TEXT NOT NULL,
            handler TEXT NOT NULL,
            status TEXT NOT NULL,
            description TEXT NOT NULL,
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS inspections (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            inspect_no TEXT NOT NULL UNIQUE,
            device_name TEXT NOT NULL,
            location TEXT NOT NULL,
            inspector TEXT NOT NULL,
            inspect_at TEXT NOT NULL,
            result TEXT NOT NULL,
            remark TEXT NOT NULL DEFAULT ''
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS contracts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            contract_no TEXT NOT NULL UNIQUE,
            partner TEXT NOT NULL,
            service_scope TEXT NOT NULL,
            start_date TEXT NOT NULL,
            end_date TEXT NOT NULL,
            amount REAL NOT NULL DEFAULT 0,
            owner_dept TEXT NOT NULL,
            status TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS parking (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            space_no TEXT NOT NULL UNIQUE,
            plate_no TEXT NOT NULL,
            owner_name TEXT NOT NULL,
            room_no TEXT NOT NULL DEFAULT '',
            card_type TEXT NOT NULL,
            valid_from TEXT NOT NULL,
            valid_to TEXT NOT NULL,
            status TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS platform_settings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            setting_key TEXT NOT NULL UNIQUE,
            setting_value TEXT NOT NULL,
            category TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )"
    );
}

/**
 * 旧库升级：补齐收费实收 / 减免 / 发票字段与车位所属房号。
 */
function db_upgrade_schema(PDO $pdo): void
{
    $feeCols = [];
    foreach ($pdo->query('PRAGMA table_info(fees)') as $col) {
        $feeCols[(string)$col['name']] = true;
    }

    $feeAdded = false;
    if (!isset($feeCols['paid_amount'])) {
        $pdo->exec('ALTER TABLE fees ADD COLUMN paid_amount REAL NOT NULL DEFAULT 0');
        $feeAdded = true;
    }
    if (!isset($feeCols['discount_amount'])) {
        $pdo->exec('ALTER TABLE fees ADD COLUMN discount_amount REAL NOT NULL DEFAULT 0');
        $feeAdded = true;
    }
    if (!isset($feeCols['invoice_no'])) {
        $pdo->exec("ALTER TABLE fees ADD COLUMN invoice_no TEXT NOT NULL DEFAULT ''");
        $feeAdded = true;
    }
    if ($feeAdded) {
        // 旧数据没有金额拆分，按缴费状态还原：已缴记全额实收，已减免记全额减免，
        // 部分缴按六成实收估算，后续可在「费用收缴」中登记尾款。
        $pdo->exec("UPDATE fees SET paid_amount = amount WHERE status = '已缴'");
        $pdo->exec("UPDATE fees SET discount_amount = amount WHERE status = '已减免'");
        $pdo->exec("UPDATE fees SET paid_amount = ROUND(amount * 0.6, 2) WHERE status = '部分缴'");
    }

    $parkingCols = [];
    foreach ($pdo->query('PRAGMA table_info(parking)') as $col) {
        $parkingCols[(string)$col['name']] = true;
    }
    if (!isset($parkingCols['room_no'])) {
        $pdo->exec("ALTER TABLE parking ADD COLUMN room_no TEXT NOT NULL DEFAULT ''");
        $pdo->exec(
            "UPDATE parking SET room_no = COALESCE((SELECT rooms.room_no FROM rooms WHERE rooms.owner_name = parking.owner_name LIMIT 1), '')"
        );
    }
}

/**
 * 写入初始数据。
 */
function db_seed_data(PDO $pdo): void
{
    $pdo->beginTransaction();

    try {
        // 账号：默认账号 + 2 名员工
        $users = [
            ['admin@heyu-prop.cn', '$2y$10$wOzxtCxxMFamSLwaUyvi9.yOfAbyWrFlRJ7fC5hVRsJwAQE2wf4H.', '周美玲', '系统管理员', '2025-11-03 09:12:00'],
            ['chen.zhihao@heyu-prop.cn', '$2y$10$Agvs8XtVVXCeB1Jm3PBhBOrE7Aj.b0Y119JhdPmO1hzrLoPo5fpky', '陈志豪', '物业主管', '2025-11-08 14:26:00'],
            ['lin.xiaoyu@heyu-prop.cn', '$2y$10$6o5azpoZiJM3gW7D47AgH.5BpHe4eOE3CYssS6XAgmvinUq/AST2e', '林晓瑜', '客服专员', '2025-11-15 10:41:00'],
        ];
        $stmt = $pdo->prepare('INSERT INTO users (username, password, display_name, role, created_at) VALUES (?, ?, ?, ?, ?)');
        foreach ($users as $row) {
            $stmt->execute($row);
        }

        // 房屋档案
        $rooms = [
            ['A-0802', 'A 栋', 8, 118.60, '三房两厅', '黄志强', '13802917654', '已入住', '2025-11-06', '2025-11-06 09:20:00'],
            ['A-1103', 'A 栋', 11, 96.40, '两房两厅', '梁淑仪', '13926184570', '已入住', '2025-11-18', '2025-11-18 11:05:00'],
            ['A-1601', 'A 栋', 16, 142.80, '四房两厅', '罗建平', '13602748319', '已入住', '2025-12-02', '2025-12-02 15:32:00'],
            ['B-0305', 'B 栋', 3, 89.20, '两房一厅', '苏婉婷', '13570396248', '已入住', '2025-12-12', '2025-12-12 10:18:00'],
            ['B-0708', 'B 栋', 7, 105.50, '三房一厅', '郑海涛', '13710852963', '空置', '2026-01-08', '2026-01-08 14:50:00'],
            ['B-1202', 'B 栋', 12, 133.70, '四房两厅', '冯国荣', '13826017439', '已入住', '2026-01-21', '2026-01-21 09:44:00'],
            ['C-0506', 'C 栋', 5, 78.30, '两房一厅', '吴少芬', '13632487510', '已入住', '2026-02-09', '2026-02-09 16:12:00'],
            ['C-0901', 'C 栋', 9, 121.40, '三房两厅', '许文杰', '13922473186', '装修中', '2026-03-04', '2026-03-04 10:36:00'],
            ['C-1503', 'C 栋', 15, 98.70, '两房两厅', '何静怡', '13544629807', '已入住', '2026-04-16', '2026-04-16 13:25:00'],
            ['D-0201', 'D 栋', 2, 66.80, '一房一厅', '邓伟明', '13802196743', '已入住', '2026-05-12', '2026-05-12 09:58:00'],
            ['D-0808', 'D 栋', 8, 112.90, '三房两厅', '蔡丽君', '13670138426', '已入住', '2026-06-23', '2026-06-23 15:07:00'],
            ['D-1406', 'D 栋', 14, 156.20, '四房两厅', '邵俊杰', '13927750368', '空置', '2026-08-19', '2026-08-19 11:40:00'],
        ];
        $stmt = $pdo->prepare('INSERT INTO rooms (room_no, building, floor, area, layout, owner_name, owner_phone, occupancy, handover_date, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($rooms as $row) {
            $stmt->execute($row);
        }

        // 费用收缴：应收、实收、减免分开记账；单据日期不早于房屋接管日期。
        $fees = [
            ['SF-2025-1108', 'A-0802', '物业管理费', '2025-11', 355.80, 355.80, 0.00, '已缴', 'FP-202511-0001', '2025-11-09 10:22:00', '2025-11-15', '2025-11-08 08:00:00'],
            ['SF-2025-1212', 'B-0305', '公共能耗分摊', '2025-12', 128.50, 128.50, 0.00, '已缴', '', '2025-12-20 15:08:00', '2025-12-31', '2025-12-15 08:00:00'],
            ['SF-2025-1207', 'A-1103', '物业管理费', '2025-12', 289.20, 289.20, 0.00, '已缴', 'FP-202512-0002', '2025-12-08 09:41:00', '2025-12-15', '2025-12-01 08:00:00'],
            ['SF-2026-0705', 'C-0506', '车位管理费', '2026-07', 300.00, 0.00, 0.00, '未缴', '', '', '2026-07-31', '2026-07-01 08:00:00'],
            ['SF-2026-0106', 'A-1601', '物业管理费', '2026-01', 428.40, 428.40, 0.00, '已缴', 'FP-202601-0003', '2026-01-07 11:16:00', '2026-01-15', '2026-01-01 08:00:00'],
            ['SF-2026-0224', 'B-1202', '公共能耗分摊', '2026-02', 156.80, 156.80, 0.00, '已缴', '', '2026-02-22 16:53:00', '2026-02-28', '2026-02-01 08:00:00'],
            ['SF-2026-0308', 'C-0901', '装修管理费', '2026-03', 800.00, 800.00, 0.00, '已缴', 'FP-202603-0004', '2026-03-11 14:35:00', '2026-03-20', '2026-03-05 08:00:00'],
            ['SF-2026-0605', 'D-0201', '物业管理费', '2026-06', 200.40, 200.40, 0.00, '已缴', '', '2026-06-06 10:02:00', '2026-06-15', '2026-06-01 08:00:00'],
            ['SF-2026-0318', 'A-0802', '物业管理费', '2026-03', 355.80, 355.80, 0.00, '已缴', 'FP-202603-0005', '2026-03-14 09:27:00', '2026-03-20', '2026-03-01 08:00:00'],
            ['SF-2026-0421', 'B-0708', '物业管理费', '2026-04', 316.50, 0.00, 316.50, '已减免', '', '', '2026-04-15', '2026-04-01 08:00:00'],
            ['SF-2026-0509', 'C-1503', '车位管理费', '2026-05', 300.00, 300.00, 0.00, '已缴', '', '2026-05-10 08:47:00', '2026-05-20', '2026-05-01 08:00:00'],
            ['SF-2026-0713', 'D-0808', '物业管理费', '2026-07', 338.70, 200.00, 0.00, '部分缴', '', '2026-07-18 15:20:00', '2026-07-31', '2026-07-01 08:00:00'],
            ['SF-2026-0702', 'A-1103', '公共能耗分摊', '2026-07', 142.30, 142.30, 0.00, '已缴', '', '2026-07-05 10:31:00', '2026-07-15', '2026-07-01 08:00:00'],
            ['SF-2026-0726', 'B-1202', '物业管理费', '2026-07', 401.10, 0.00, 0.00, '未缴', '', '', '2026-07-31', '2026-07-01 08:00:00'],
            ['SF-2026-0817', 'C-0506', '物业管理费', '2026-08', 234.90, 234.90, 0.00, '已缴', 'FP-202608-0006', '2026-08-16 09:12:00', '2026-08-25', '2026-08-01 08:00:00'],
            ['SF-2026-0904', 'D-1406', '物业管理费', '2026-09', 468.60, 0.00, 0.00, '未缴', '', '', '2026-09-30', '2026-09-01 08:00:00'],
        ];
        $stmt = $pdo->prepare('INSERT INTO fees (bill_no, room_no, fee_type, period, amount, paid_amount, discount_amount, status, invoice_no, paid_at, due_date, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($fees as $row) {
            $stmt->execute($row);
        }

        // 报修工单：受理时间均晚于房屋接管日期
        $orders = [
            ['BX-2025-1102', 'A-0802', '水电维修', '2025-11-10 09:26:00', '陈志豪', '已完成', '厨房水龙头漏水，阀芯老化需更换', '2025-11-10 09:20:00'],
            ['BX-2025-1221', 'B-0305', '门窗维修', '2025-12-21 14:05:00', '李国栋', '已完成', '阳台推拉门滑轮卡滞，开关不畅', '2025-12-21 13:58:00'],
            ['BX-2025-1205', 'A-1601', '空调维修', '2025-12-06 10:48:00', '李国栋', '已回访', '客厅空调制冷不足，需加注冷媒', '2025-12-06 10:40:00'],
            ['BX-2026-0213', 'C-0506', '公共设施', '2026-02-13 16:20:00', '陈志豪', '已完成', '楼层走廊照明灯管闪烁', '2026-02-13 16:11:00'],
            ['BX-2026-0208', 'B-1202', '水电维修', '2026-02-09 08:55:00', '黄建军', '已完成', '卫生间下水道返味，需疏通存水弯', '2026-02-09 08:47:00'],
            ['BX-2026-0315', 'C-0901', '装修配合', '2026-03-17 11:30:00', '陈志豪', '已完成', '装修材料进场电梯使用协调', '2026-03-17 11:22:00'],
            ['BX-2026-0523', 'D-0201', '门窗维修', '2026-05-23 15:42:00', '黄建军', '已回访', '入户门锁芯转动发涩', '2026-05-23 15:35:00'],
            ['BX-2026-0531', 'C-1503', '空调维修', '2026-06-01 09:18:00', '李国栋', '处理中', '卧室空调内机滴水', '2026-06-01 09:10:00'],
            ['BX-2026-0718', 'D-0808', '水电维修', '2026-07-19 13:36:00', '黄建军', '处理中', '电表箱空开偶发跳闸', '2026-07-19 13:28:00'],
            ['BX-2026-0827', 'A-1103', '公共设施', '2026-08-28 10:12:00', '陈志豪', '待受理', '单元门禁读卡器无响应', '2026-08-28 10:05:00'],
            ['BX-2026-0911', 'B-0708', '其他', '2026-09-12 16:48:00', '林晓瑜', '待受理', '空置房定期通风与保洁申请', '2026-09-12 16:40:00'],
        ];
        $stmt = $pdo->prepare('INSERT INTO work_orders (order_no, room_no, repair_type, accepted_at, handler, status, description, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($orders as $row) {
            $stmt->execute($row);
        }

        // 设备巡检
        $inspections = [
            ['XJ-2025-1105', '1 号客梯', 'A 栋电梯机房', '黄建军', '2025-11-05 09:30:00', '正常', '曳引机运行平稳，限速器铅封完好'],
            ['XJ-2025-1121', '消防水泵', '地下泵房', '李国栋', '2025-11-21 15:10:00', '正常', '压力表读数 0.62MPa，在额定区间'],
            ['XJ-2025-1209', '2 号客梯', 'B 栋电梯机房', '黄建军', '2025-12-09 10:05:00', '异常', '平层精度偏差 12mm，已报维保单位'],
            ['XJ-2026-0107', '配电房低压柜', '地下一层配电房', '陈志豪', '2026-01-07 14:20:00', '正常', '各回路指示灯正常，柜内无异常发热'],
            ['XJ-2026-0216', '生活水箱', '屋顶水箱间', '李国栋', '2026-02-16 09:45:00', '待复检', '液位计读数偏低，安排二次抄表核对'],
            ['XJ-2026-0310', '消防报警主机', '消防控制室', '黄建军', '2026-03-10 11:12:00', '正常', '主备电切换校验通过'],
            ['XJ-2026-0425', '3 号货梯', 'C 栋电梯机房', '陈志豪', '2026-04-25 16:02:00', '正常', '门锁触点清洁完毕，运行无异响'],
            ['XJ-2026-0604', '发电机', '地下设备间', '李国栋', '2026-06-04 08:38:00', '异常', '试机时排烟温度偏高，联系厂家检查'],
            ['XJ-2026-0716', '道闸一体机', '东门车行道', '黄建军', '2026-07-16 15:26:00', '正常', '车牌识别率抽测 98%'],
            ['XJ-2026-0829', '二次供水变频泵', '地下泵房', '陈志豪', '2026-08-29 10:50:00', '正常', '变频器频率 42Hz，出口压力稳定'],
            ['XJ-2026-0915', '消防水泵', '地下泵房', '李国栋', '2026-09-15 09:08:00', '待复检', '启动后有轻微异响，待拆检轴承'],
        ];
        $stmt = $pdo->prepare('INSERT INTO inspections (inspect_no, device_name, location, inspector, inspect_at, result, remark) VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($inspections as $row) {
            $stmt->execute($row);
        }

        // 合同管理：9 份外包合同年度合计 20,100 元，约为年度物业费测算收入
        // 47,538 元（1,320.5㎡ × 3 元 × 12 个月）的 42%，与在管规模匹配。
        // status 仅记录人工终止；到期 / 即将到期按 end_date 实时计算，不手工填写。
        $contracts = [
            ['HT-2025-1102', '广州洁美环境工程有限公司', '公共区域日常保洁与垃圾分类清运（每周两次）', '2025-11-01', '2026-10-31', 3600.00, '环境管理部', '已到期'],
            ['HT-2025-1118', '广州中安电梯工程有限公司', '小区 3 台电梯年度维保与急修', '2025-11-15', '2026-11-14', 4800.00, '工程管理部', '已到期'],
            ['HT-2025-1204', '广东绿源园林建设有限公司', '小区绿化养护与季节性补植', '2025-12-01', '2026-11-30', 1200.00, '环境管理部', '已到期'],
            ['HT-2026-0106', '广州安泰保安服务有限公司', '与相邻小区共用门岗，白班值守与园区巡逻费用分摊', '2026-01-01', '2026-12-31', 3600.00, '秩序维护部', '履行中'],
            ['HT-2026-0211', '广州捷停智能科技有限公司', '停车场道闸与车牌识别系统维护', '2026-02-01', '2027-01-31', 1200.00, '客户服务部', '履行中'],
            ['HT-2026-0316', '广东华建机电安装有限公司', '消防设施年度检测与联动试验', '2026-03-01', '2027-02-28', 1800.00, '工程管理部', '履行中'],
            ['HT-2026-0512', '广州水清环保科技有限公司', '二次供水水箱清洗与水质检测（每半年一次）', '2026-05-01', '2027-04-30', 1200.00, '工程管理部', '履行中'],
            ['HT-2026-0708', '广州众联网络科技有限公司', '门禁与可视对讲系统维保', '2026-07-01', '2027-06-30', 1200.00, '客户服务部', '履行中'],
            ['HT-2026-0903', '广东恒信会计师事务所', '物业费收支专项审计服务', '2026-09-01', '2026-12-31', 1500.00, '财务管理部', '履行中'],
        ];
        $stmt = $pdo->prepare('INSERT INTO contracts (contract_no, partner, service_scope, start_date, end_date, amount, owner_dept, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($contracts as $row) {
            $stmt->execute($row);
        }

        // 停车场管理：车位号与业主房号所在楼栋一致（仅 A-D 四栋），
        // 并以 room_no 关联房屋，而非按姓名匹配。
        $parking = [
            ['P-A-018', '粤A 7F3K2', '黄志强', 'A-0802', '年卡', '2025-11-06', '2026-11-05', '已过期'],
            ['P-A-026', '粤A 2M8Q9', '梁淑仪', 'A-1103', '季卡', '2026-01-12', '2026-10-11', '已过期'],
            ['P-A-011', '粤A 9C4L6', '罗建平', 'A-1601', '月卡', '2026-08-05', '2026-10-04', '已过期'],
            ['P-B-034', '粤A 5T1N7', '苏婉婷', 'B-0305', '年卡', '2026-02-18', '2027-02-17', '正常'],
            ['P-B-007', '粤A 8H6R3', '冯国荣', 'B-1202', '季卡', '2026-06-20', '2026-09-19', '已过期'],
            ['P-C-022', '粤A 3D9V5', '吴少芬', 'C-0506', '月卡', '2026-07-01', '2026-09-30', '已过期'],
            ['P-C-005', '粤A 6B2X8', '何静怡', 'C-1503', '年卡', '2026-04-16', '2027-04-15', '正常'],
            ['P-D-017', '粤A 1K7W4', '邓伟明', 'D-0201', '月卡', '2026-05-12', '2026-09-11', '已过期'],
            ['P-D-009', '粤A 4P5Z1', '蔡丽君', 'D-0808', '季卡', '2026-06-23', '2026-09-22', '已过期'],
            ['P-D-013', '粤A 0Y8J6', '邵俊杰', 'D-1406', '年卡', '2026-08-19', '2027-08-18', '正常'],
            ['P-C-002', '粤A 7L3S9', '许文杰', 'C-0901', '月卡', '2026-08-01', '2026-10-31', '已过期'],
            ['P-B-021', '粤A 2N6G5', '郑海涛', 'B-0708', '季卡', '2026-06-15', '2026-09-14', '已过期'],
        ];
        $stmt = $pdo->prepare('INSERT INTO parking (space_no, plate_no, owner_name, room_no, card_type, valid_from, valid_to, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($parking as $row) {
            $stmt->execute($row);
        }

        // 平台参数
        $settings = [
            ['物业费计费单价', '3.00 元/平方米·月', '收费规则', '2026-09-01 09:00:00'],
            ['公共能耗分摊方式', '按建筑面积比例分摊', '收费规则', '2026-08-15 10:20:00'],
            ['报修受理时限', '2 小时', '服务标准', '2026-07-06 14:35:00'],
            ['工单回访时限', '完工后 48 小时', '服务标准', '2026-07-06 14:36:00'],
            ['设备巡检周期', '电梯半月一次，水泵每月一次', '工程管理', '2026-06-18 11:10:00'],
            ['停车场月卡标准价', '300.00 元/月', '收费规则', '2026-05-09 16:45:00'],
            ['合同到期提醒', '提前 60 天', '合同管理', '2026-04-22 09:55:00'],
            ['服务热线', '020-8765 4321', '客户服务', '2026-03-11 15:28:00'],
            ['账期结算日', '每月 25 日', '财务管理', '2026-02-27 10:05:00'],
        ];
        $stmt = $pdo->prepare('INSERT INTO platform_settings (setting_key, setting_value, category, updated_at) VALUES (?, ?, ?, ?)');
        foreach ($settings as $row) {
            $stmt->execute($row);
        }

        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}
