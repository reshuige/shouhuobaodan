# 报单状态流转逻辑

## 1. 状态定义

- `pending_review` 待审核
- `pending_shipment` 待发货
- `shipped` 已发货
- `signed` 已签收
- `stored` 已入库
- `qc_done` 已质检
- `completed` 已完成
- `paid` 已打款
- `returned` 已退货
- `cancelled` 已取消

## 2. 允许流转

- `pending_review -> pending_shipment | cancelled`
- `pending_shipment -> shipped | cancelled`
- `shipped -> signed | returned`
- `signed -> stored | returned`
- `stored -> qc_done | returned`
- `qc_done -> completed | returned`
- `completed -> paid`
- `paid -> (终态)`
- `returned -> (终态)`
- `cancelled -> (终态)`

## 3. 日志规则

- 用户提交报单时写入一条初始日志：`null -> pending_review`
- 后台每次变更状态写入 `order_logs`
- 后台打款并标记 `paid` 时，如果报单状态变化，则写入状态日志

## 4. 关键校验

用户提交报单前必须满足：

- 手机号存在
- 姓名存在
- 身份证号存在
- 实名状态为 `approved`
- 已配置有效银行卡
- 系统设置 `enable_order = 1`
