# 后端接口设计（MVP）

Base URL: `/api`

统一响应：

```json
{
  "code": 0,
  "msg": "ok",
  "data": {}
}
```

- `code = 0` 成功
- `code != 0` 失败

## 1. 用户端接口

### 1.1 认证

1. `POST /auth/register`
- 入参：`mobile, verify_code, name, id_card, password`
- 说明：手机号唯一，验证码为调试码 `123456`

2. `POST /auth/login`
- 入参：`mobile, password`

3. `POST /auth/logout`

### 1.2 个人资料

1. `GET /user/me`
- 返回：用户信息、实名信息、银行卡信息、报单状态统计

2. `POST /user/profile`
- 入参：`name, id_card, avatar`

3. `POST /user/verify`
- 入参：`real_name, id_card, id_card_front, id_card_back, handheld_id_card`
- 说明：提交后实名状态变为 `pending`

4. `POST /user/bank`
- 入参：`account_name, bank_name, bank_branch, bank_card_no, reserved_mobile`

### 1.3 行情与地址

1. `GET /quotes/list`
- 返回：仅前台展示且启用的品类，含涨跌状态

2. `GET /addresses/default`
- 返回：当前启用地址中的默认地址

### 1.4 报单

1. `POST /orders/create`
- 入参：`quote_category_id, quantity, express_company, express_no, is_storage, remark, image_urls`
- 前置校验：实名通过 + 银行卡存在 + 系统开启报单

2. `GET /orders/list`
- Query：`status, page, limit`

3. `GET /orders/detail`
- Query：`id`
- 返回：报单详情、状态日志、打款信息

### 1.5 打款记录

1. `GET /payments/list`

### 1.6 上传

1. `POST /upload/image`
- FormData：`file`
- 说明：登录后可传，限制 `jpg/jpeg/png/webp` 且 <=2MB

## 2. 后台接口

### 2.1 认证

1. `POST /admin/auth/login`
- 入参：`username, password`

2. `POST /admin/auth/logout`

3. `GET /admin/me`

### 2.2 控制台

1. `GET /admin/dashboard`
- 返回：用户数、报单数、待审核、待打款、今日统计等

### 2.3 用户管理

1. `GET /admin/users/list`
- Query：`keyword, status, page, limit`
- 返回：Layui table 格式

2. `GET /admin/users/detail`
- Query：`id`

3. `POST /admin/users/toggle`
- 入参：`id, status`

### 2.4 实名审核

1. `GET /admin/verifications/list`
- Query：`status, page, limit`

2. `POST /admin/verifications/review`
- 入参：`user_id, status(approved/rejected), reject_reason`

### 2.5 银行卡管理

1. `GET /admin/banks/list`
- Query：`keyword, page, limit`

### 2.6 行情管理

1. `GET /admin/quotes/list`

2. `POST /admin/quotes/save`
- 入参：`id(可空), name, category_name, today_price, yesterday_price, is_show, sort_order, remark, status`
- 说明：自动计算 `change_amount`，并写入/更新当日价格日志

3. `POST /admin/quotes/delete`
- 入参：`id`（仅超级管理员）

4. `GET /admin/quotes/history`
- Query：`category_id`

### 2.7 报单管理

1. `GET /admin/orders/list`
- Query：`keyword, status, page, limit`

2. `GET /admin/orders/detail`
- Query：`id`

3. `POST /admin/orders/update`
- 入参：`id, status, final_amount, remark`
- 说明：按状态机校验流转并写入日志

### 2.8 地址管理

1. `GET /admin/addresses/list`

2. `POST /admin/addresses/save`
- 入参：`id(可空), receiver_name, receiver_mobile, province, city, district, detail_address, remark, is_default, status`

3. `POST /admin/addresses/delete`
- 入参：`id`（仅超级管理员）

4. `POST /admin/addresses/set-default`
- 入参：`id`

### 2.9 打款管理

1. `GET /admin/payments/list`
- Query：`keyword, status, page, limit`

2. `POST /admin/payments/save`
- 入参：`id(可空), order_id, should_amount, actual_amount, payment_method, payment_time, status, remark`
- 说明：当状态为 `paid` 时联动报单状态为 `paid`

### 2.10 系统设置

1. `GET /admin/settings/list`

2. `POST /admin/settings/save`
- 入参：`key, value`（仅超级管理员）
