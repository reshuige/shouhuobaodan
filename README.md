# 茅台酒回收报单系统 MVP（PHP + MySQL + Layui）

本项目提供一个可运行的 MVP，覆盖核心流程：

`注册登录 -> 完善实名与收款 -> 查看行情 -> 提交报单 -> 后台审核更新状态 -> 登记打款`

## 1. 技术栈

- 后端：PHP 8+
- 数据库：MySQL 5.7+/8.0+
- 前端：Layui + 原生 JS
- 会话：PHP Session

## 2. 项目目录结构

```text
baodan/
├── app/
│   ├── bootstrap.php
│   └── controllers/
│       ├── AdminController.php
│       └── UserController.php
├── config/
│   ├── config.example.php
│   └── config.php
├── database/
│   └── schema.sql
├── docs/
│   ├── api.md
│   └── status-flow.md
├── public/
│   ├── api/
│   │   └── index.php
│   ├── admin/
│   │   ├── login.php
│   │   ├── index.php
│   │   ├── dashboard.php
│   │   ├── users.php
│   │   ├── verifications.php
│   │   ├── banks.php
│   │   ├── quotes.php
│   │   ├── orders.php
│   │   ├── addresses.php
│   │   ├── payments.php
│   │   └── settings.php
│   ├── h5/
│   │   ├── login.php
│   │   ├── register.php
│   │   ├── index.php
│   │   ├── order_create.php
│   │   ├── orders.php
│   │   ├── order_detail.php
│   │   ├── address.php
│   │   ├── profile.php
│   │   ├── verify.php
│   │   ├── bank.php
│   │   └── payments.php
│   ├── assets/
│   │   ├── css/common.css
│   │   └── js/common.js
│   ├── uploads/
│   ├── index.php
│   └── router.php
└── README.md
```

## 3. 初始化数据库

1. 创建数据库并导入脚本：

```sql
SOURCE /绝对路径/baodan/database/schema.sql;
```

2. 脚本已包含：
- 默认管理员账号：`admin`
- 默认管理员密码：`Admin@123`
- 示例行情品类
- 默认收货地址
- 默认系统配置

## 4. 配置数据库

编辑 [`config/config.php`](/Users/sunyang/web应用/2026文件/baodan/config/config.php)（已按你提供信息写入）：

- dbname: `baodan`
- username: `baodan`
- password: `4bzJFytacwjxBZMD`

如 MySQL 不在本机，请修改 `host` 和 `port`。

## 5. 启动项目

在项目根目录执行：

```bash
php -S 127.0.0.1:8080 public/router.php
```

访问：

- 用户端 H5：`http://127.0.0.1:8080/h5/index.php`
- 后台管理：`http://127.0.0.1:8080/admin/login.php`
- 系统首页：`http://127.0.0.1:8080/`
- 安装向导：`http://127.0.0.1:8080/install.php`

## 5.1 一键安装（install.php）

如果你不想手动导入 SQL，可使用安装页：

1. 打开 `http://127.0.0.1:8080/install.php`
2. 填写数据库连接信息
3. 点击“开始安装”，自动完成：
- 创建数据库（如不存在）
- 导入 [`database/schema.sql`](/Users/sunyang/web应用/2026文件/baodan/database/schema.sql)
- 写入 [`config/config.php`](/Users/sunyang/web应用/2026文件/baodan/config/config.php)
- 生成安装锁文件 `database/install.lock`

注意：
- 若要重复安装并清空旧数据，勾选“强制重新安装”。
- 生产环境安装后建议删除 [`public/install.php`](/Users/sunyang/web应用/2026文件/baodan/public/install.php)。

## 6. MVP 已实现功能

### 用户端

- 注册/登录/退出
- 个人资料维护
- 实名认证资料提交（含图片上传）
- 银行卡收款信息维护
- 今日行情查看
- 发货报单提交（含数量、快递、备注、图片）
- 我的报单列表/详情/状态流转日志
- 收货地址查看与一键复制
- 打款记录查看

### 后台端

- 管理员登录
- 控制台统计
- 用户管理（搜索、详情、启停）
- 实名审核（通过/驳回）
- 银行卡信息查看
- 行情品类管理（增删改、排序、显示、历史价格）
- 报单管理（列表、详情、状态更新、结算金额）
- 收货地址管理（增删改、默认地址）
- 打款记录管理（新增/编辑，打款后可联动报单）
- 系统设置管理

## 7. 默认调试说明

- 注册验证码为固定值：`123456`
- 上传仅允许 `jpg/jpeg/png/webp`，最大 2MB
- 身份证号与银行卡号在后台列表中脱敏显示

## 8. 接口与流程文档

- 接口文档：[`docs/api.md`](/Users/sunyang/web应用/2026文件/baodan/docs/api.md)
- 状态流转：[`docs/status-flow.md`](/Users/sunyang/web应用/2026文件/baodan/docs/status-flow.md)
