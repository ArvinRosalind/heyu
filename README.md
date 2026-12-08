# 和裕物业服务平台

广东和裕物业管理有限公司内部使用的物业服务业务平台，覆盖房屋档案、费用收缴、报修工单、设备巡检、合同管理与停车场管理等日常物业工作场景。

## 系统简介

平台以房屋档案为主线，把业主信息、收费单据、报修工单、巡检记录、外包合同与车位月卡归集到同一套台账中，减少物业服务中心在各份电子表格之间反复核对的工作量。

- 公司名称：广东和裕物业管理有限公司
- 系统品牌：hyprop
- 主站地址：http://127.0.0.1:8801
- 合作方联调服务：http://127.0.0.1:8802

## 技术栈

| 项目 | 说明 |
|---|---|
| 运行环境 | PHP 8.1（内置服务器） |
| 数据存储 | SQLite 3，文件位于 `data/hyprop.db` |
| 数据访问 | PDO + 预处理语句 |
| 前端 | 原生 HTML / CSS，无外部依赖 |
| 会话 | PHP Session + HttpOnly Cookie |
| 请求校验 | 表单 POST 均校验 CSRF 令牌 |

## 功能模块

| 模块 | 页面 | 说明 |
|---|---|---|
| 工作台 | `dashboard.php` | 在管房屋、收缴率、待办工单、异常巡检与合同到期提醒 |
| 房屋档案 | `rooms.php` / `room_detail.php` | 按房号、业主、楼栋、户型、入住状态筛选，查看房屋、业主、车位与历史单据 |
| 费用收缴 | `fees.php` / `fee_detail.php` | 按单号、房号、类型、账期、状态筛选；登记收款、减免、开票与作废，查看应收/实收/减免/未收 |
| 报修工单 | `repairs.php` | 工单筛选与新建受理，受理后进入派单队列 |
| 设备巡检 | `inspections.php` | 电梯、水泵、配电等设备巡检记录筛选、录入与复检 |
| 合同管理 | `contracts.php` / `contract_detail.php` | 外包合同筛选、期限与金额核算、续签与终止，到期状态按到期日实时计算 |
| 停车场管理 | `parking.php` | 车位、房号、车牌、车主、卡类型筛选，按有效期核算状态并办理续期 |
| 系统设置 | `settings.php` | 个人资料、登录口令、物业账号开通与角色调整、业务参数 |

全部业务页面均需登录后访问，未登录访问任意业务页面会跳转到登录页。

## 启动方式

### 一键启动（推荐）

Windows：

```bat
run.bat
```

Linux / macOS（Git Bash）：

```bash
./run.sh
```

脚本会同时拉起主站（8801）与合作方联调服务（8802）。

### 手动启动

```bash
# 主站
"../php81/php.exe" -S 127.0.0.1:8801 -t public

# 合作方联调服务（另开一个终端）
"../php81/php.exe" -S 127.0.0.1:8802 -t "../partner-hyprop-bridge/public"
```

启动后浏览器访问 http://127.0.0.1:8801/index.php 。

### 单独启动联调服务

```bat
cd ..\partner-hyprop-bridge
run.bat
```

## 默认账号

| 登录账号 | 初始口令 | 姓名 | 岗位角色 |
|---|---|---|---|
| admin@heyu-prop.cn | Hyprop@2026 | 周美玲 | 系统管理员 |
| chen.zhihao@heyu-prop.cn | Heyu@2026 | 陈志豪 | 物业主管 |
| lin.xiaoyu@heyu-prop.cn | Heyu@2026 | 林晓瑜 | 客服专员 |

正式投入使用前，请在「系统设置 - 修改登录口令」中逐一修改默认口令，并将账号口令纳入物业服务中心的账号管理制度。

## 数据库重置

业务数据在首次访问时自动创建。如需恢复初始数据：

1. 停止主站服务；
2. 删除 `data/hyprop.db`；
3. 重新启动主站并访问任意页面，系统会重新建表并写入初始数据。

## 目录结构

```text
heyu-property/
├── app/
│   ├── bootstrap.php      启动引导：会话、常量、辅助函数
│   ├── db.php             数据库连接、建表与初始数据
│   ├── auth.php           登录、登出、CSRF 与会话
│   └── layout.php         页面框架与导航
├── data/
│   └── hyprop.db          业务数据库（首次访问自动生成）
├── docs/                  历史接口整改台账（内部资料）
├── public/                Web 根目录
│   ├── index.php          登录页
│   ├── dashboard.php      工作台
│   ├── rooms.php          房屋档案
│   ├── room_detail.php    房屋详情
│   ├── fees.php           费用收缴
│   ├── fee_detail.php     收费单详情
│   ├── repairs.php        报修工单
│   ├── inspections.php    设备巡检
│   ├── contracts.php      合同管理
│   ├── contract_detail.php 合同详情
│   ├── parking.php        停车场管理
│   ├── settings.php       系统设置
│   ├── assets/style.css   样式表
│   ├── uploads/           上传文件目录
│   └── hyprop-*/          业务接口目录
├── README.md
├── run.bat
└── run.sh
```

## 合作方联调服务

`partner-hyprop-bridge` 为独立进程，向合作方停车与门禁系统提供网关状态与交换数据：

| 路径 | 说明 |
|---|---|
| `/index.php` | 网关概览（网关名、服务名、在线状态、记录数） |
| `/status.php` | 运行状态、接口版本与最近同步时间 |
| `/exchange.php` | 停车场与门禁数据交换明细 |

## 使用范围

本系统仅供广东和裕物业管理有限公司在内部授权环境中部署使用，房屋、业主、收费与合同数据属企业内部资料，请按公司档案管理与信息安全制度保管与备份。
