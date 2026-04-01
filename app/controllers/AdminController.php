<?php

function admin_auth_login(): void
{
    $data = request_data();
    $username = trim($data['username'] ?? '');
    $password = (string) ($data['password'] ?? '');

    if ($username === '' || $password === '') {
        json_error('账号或密码不能为空');
    }

    $stmt = db()->prepare('SELECT * FROM admins WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $admin = $stmt->fetch();

    if (!$admin || !password_verify($password, $admin['password'])) {
        json_error('账号或密码错误');
    }
    if ((int) $admin['status'] !== 1) {
        json_error('管理员账号已禁用');
    }

    $_SESSION['admin_id'] = (int) $admin['id'];
    log_login('admin', (int) $admin['id']);

    json_success([
        'admin_id' => (int) $admin['id'],
        'username' => $admin['username'],
        'role' => $admin['role'],
    ], '登录成功');
}

function admin_auth_logout(): void
{
    unset($_SESSION['admin_id']);
    json_success(null, '已退出');
}

function admin_me(): void
{
    $admin = require_admin();
    unset($admin['password']);
    json_success($admin);
}

function admin_dashboard(): void
{
    require_admin();
    ensure_inventory_tables();

    $users = (int) db()->query('SELECT COUNT(*) c FROM users')->fetch()['c'];
    $orders = (int) db()->query('SELECT COUNT(*) c FROM orders')->fetch()['c'];
    $pendingReview = (int) db()->query("SELECT COUNT(*) c FROM orders WHERE status='pending_review'")->fetch()['c'];
    $storedCount = (int) db()->query("SELECT COUNT(*) c FROM orders WHERE status='stored'")->fetch()['c'];
    $qcDoneCount = (int) db()->query("SELECT COUNT(*) c FROM orders WHERE status='qc_done'")->fetch()['c'];
    $pendingPayment = (int) db()->query("SELECT COUNT(*) c FROM orders WHERE status='completed'")->fetch()['c'];
    $todayOrder = (int) db()->query('SELECT COUNT(*) c FROM orders WHERE DATE(created_at)=CURDATE()')->fetch()['c'];
    $todayPayment = (float) db()->query("SELECT IFNULL(SUM(actual_amount),0) c FROM payments WHERE status='paid' AND DATE(payment_time)=CURDATE()")->fetch()['c'];

    $quoteUpdated = db()->query('SELECT updated_at FROM quote_categories ORDER BY updated_at DESC LIMIT 1')->fetch();
    $inventoryTotal = 0;
    $inventoryAmount = 0.0;
    if (table_exists('inventory_transactions')) {
        $inventoryRow = db()->query("
            SELECT
              IFNULL(SUM(CASE WHEN trans_type='in' THEN quantity ELSE -quantity END),0) AS qty,
              IFNULL(SUM(CASE WHEN trans_type='in' THEN cost_amount ELSE -cost_amount END),0) AS amt
            FROM inventory_transactions
        ")->fetch();
        $inventoryTotal = (int) ($inventoryRow['qty'] ?? 0);
        $inventoryAmount = (float) ($inventoryRow['amt'] ?? 0);
    }

    json_success([
        'users' => $users,
        'orders' => $orders,
        'pending_review' => $pendingReview,
        'stored' => $storedCount,
        'qc_done' => $qcDoneCount,
        'pending_payment' => $pendingPayment,
        'inventory_total' => $inventoryTotal,
        'inventory_amount' => $inventoryAmount,
        'today_order' => $todayOrder,
        'today_payment' => $todayPayment,
        'quote_updated_at' => $quoteUpdated['updated_at'] ?? null,
    ]);
}

function admin_users_list(): void
{
    require_admin();

    $keyword = trim($_GET['keyword'] ?? '');
    $status = trim($_GET['status'] ?? '');
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $limit = max(1, min(100, (int) ($_GET['limit'] ?? 15)));
    $offset = ($page - 1) * $limit;

    $where = ' WHERE 1=1';
    $params = [];

    if ($keyword !== '') {
        $where .= ' AND (u.mobile LIKE ? OR u.name LIKE ?)';
        $params[] = "%{$keyword}%";
        $params[] = "%{$keyword}%";
    }

    if ($status !== '') {
        $where .= ' AND u.status = ?';
        $params[] = (int) $status;
    }

    $countSql = 'SELECT COUNT(*) c FROM users u' . $where;
    $countStmt = db()->prepare($countSql);
    $countStmt->execute($params);
    $count = (int) $countStmt->fetch()['c'];

    $sql = "SELECT u.id, u.mobile, u.name, u.id_card, u.realname_status, u.status, u.created_at,
                   (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id) AS order_count
            FROM users u {$where}
            ORDER BY u.id DESC LIMIT {$offset}, {$limit}";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id_card_masked'] = mask_id_card($row['id_card']);
        $row['bank_count'] = count_user_payout_accounts((int) $row['id']);
        unset($row['id_card']);
    }

    layui_table($rows, $count);
}

function admin_user_detail(): void
{
    require_admin();
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        json_error('参数错误');
    }

    $stmt = db()->prepare('SELECT id, mobile, name, id_card, avatar, realname_status, status, created_at, updated_at FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $user = $stmt->fetch();

    if (!$user) {
        json_error('用户不存在');
    }

    $verifyStmt = db()->prepare('SELECT * FROM user_verify WHERE user_id = ? LIMIT 1');
    $verifyStmt->execute([$id]);
    $verify = $verifyStmt->fetch();
    if ($verify) {
        $verify['id_card_masked'] = mask_id_card($verify['id_card'] ?? '');
    }

    $bank = fetch_user_primary_payout($id);
    $payoutAccounts = fetch_user_payout_accounts($id);

    $summary = [
        'orders_total' => 0,
        'payments_total' => 0,
        'pending_payment_count' => 0,
        'pending_payment_amount' => 0.0,
        'paid_amount' => 0.0,
        'order_status' => [],
    ];

    $countStmt = db()->prepare('SELECT COUNT(*) c FROM orders WHERE user_id = ?');
    $countStmt->execute([$id]);
    $summary['orders_total'] = (int) ($countStmt->fetch()['c'] ?? 0);

    $payCountStmt = db()->prepare('SELECT COUNT(*) c FROM payments WHERE user_id = ?');
    $payCountStmt->execute([$id]);
    $summary['payments_total'] = (int) ($payCountStmt->fetch()['c'] ?? 0);

    $pendingPayStmt = db()->prepare("SELECT COUNT(*) c, IFNULL(SUM(should_amount),0) amt FROM payments WHERE user_id = ? AND status = 'pending'");
    $pendingPayStmt->execute([$id]);
    $pendingPay = $pendingPayStmt->fetch();
    $summary['pending_payment_count'] = (int) ($pendingPay['c'] ?? 0);
    $summary['pending_payment_amount'] = (float) ($pendingPay['amt'] ?? 0);

    $paidAmtStmt = db()->prepare("SELECT IFNULL(SUM(actual_amount),0) amt FROM payments WHERE user_id = ? AND status = 'paid'");
    $paidAmtStmt->execute([$id]);
    $summary['paid_amount'] = (float) ($paidAmtStmt->fetch()['amt'] ?? 0);

    $statusStmt = db()->prepare('SELECT status, COUNT(*) c FROM orders WHERE user_id = ? GROUP BY status');
    $statusStmt->execute([$id]);
    while ($row = $statusStmt->fetch()) {
        $summary['order_status'][$row['status']] = (int) $row['c'];
    }

    $recentOrdersStmt = db()->prepare('SELECT id, order_no, product_name_snapshot, quantity, estimated_amount, final_amount, status, created_at FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 5');
    $recentOrdersStmt->execute([$id]);
    $recentOrders = $recentOrdersStmt->fetchAll();
    foreach ($recentOrders as &$recentOrder) {
        $recentOrder['status_text'] = fetch_order_status_map()[$recentOrder['status']] ?? $recentOrder['status'];
    }

    $recentPaymentsStmt = db()->prepare('SELECT p.id, p.payment_no, p.order_id, p.should_amount, p.actual_amount, p.status, p.payment_time, p.created_at, o.order_no FROM payments p LEFT JOIN orders o ON o.id = p.order_id WHERE p.user_id = ? ORDER BY p.id DESC LIMIT 5');
    $recentPaymentsStmt->execute([$id]);
    $recentPayments = $recentPaymentsStmt->fetchAll();

    $user['id_card_masked'] = mask_id_card($user['id_card']);
    json_success([
        'user' => $user,
        'verify' => $verify,
        'bank' => $bank,
        'payout_accounts' => $payoutAccounts,
        'summary' => $summary,
        'recent_orders' => $recentOrders,
        'recent_payments' => $recentPayments,
    ]);
}

function admin_user_payout_review(): void
{
    $admin = require_admin();
    ensure_payout_accounts_table();

    $data = request_data();
    $userId = (int) ($data['user_id'] ?? 0);
    $status = trim((string) ($data['status'] ?? ''));
    $remark = trim((string) ($data['remark'] ?? ''));

    if ($userId <= 0 || !in_array($status, ['approved', 'rejected'], true)) {
        json_error('参数错误');
    }

    if (!table_exists('user_payout_accounts')) {
        json_error('收款账户表不存在');
    }

    $checkStmt = db()->prepare('SELECT COUNT(*) FROM user_payout_accounts WHERE user_id = ? AND status = 1');
    $checkStmt->execute([$userId]);
    if ((int) $checkStmt->fetchColumn() <= 0) {
        json_error('该用户暂无可审核的收款信息');
    }

    $stmt = db()->prepare('UPDATE user_payout_accounts SET review_status = ?, review_remark = ?, reviewed_at = NOW(), reviewed_by = ? WHERE user_id = ? AND status = 1');
    $stmt->execute([
        $status,
        $remark !== '' ? $remark : null,
        (int) ($admin['id'] ?? 0),
        $userId,
    ]);

    log_operation('users', 'payout_review', $userId, [
        'status' => $status,
        'remark' => $remark,
    ], $admin);

    json_success(null, $status === 'approved' ? '收款信息已通过' : '收款信息已驳回');
}

function admin_user_toggle(): void
{
    $admin = require_admin();
    $data = request_data();
    $id = (int) ($data['id'] ?? 0);
    $status = (int) ($data['status'] ?? 1);

    if ($id <= 0 || !in_array($status, [0, 1], true)) {
        json_error('参数错误');
    }

    $stmt = db()->prepare('UPDATE users SET status = ? WHERE id = ?');
    $stmt->execute([$status, $id]);
    log_operation('users', 'toggle_status', $id, ['status' => $status], $admin);

    json_success(null, '操作成功');
}

function admin_verify_list(): void
{
    require_admin();

    $status = trim($_GET['status'] ?? '');
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $limit = max(1, min(100, (int) ($_GET['limit'] ?? 15)));
    $offset = ($page - 1) * $limit;

    $where = ' WHERE 1=1';
    $params = [];
    if ($status !== '') {
        $where .= ' AND v.status = ?';
        $params[] = $status;
    }

    $countStmt = db()->prepare('SELECT COUNT(*) c FROM user_verify v' . $where);
    $countStmt->execute($params);
    $count = (int) $countStmt->fetch()['c'];

    $sql = "SELECT v.id, v.user_id, v.real_name, v.id_card, v.id_card_front, v.id_card_back, v.handheld_id_card, v.status, v.reject_reason, v.created_at,
                   u.mobile
            FROM user_verify v
            LEFT JOIN users u ON u.id = v.user_id
            {$where}
            ORDER BY v.id DESC LIMIT {$offset}, {$limit}";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id_card_masked'] = mask_id_card($row['id_card']);
    }

    layui_table($rows, $count);
}

function admin_verify_review(): void
{
    $admin = require_admin();
    $data = request_data();

    $userId = (int) ($data['user_id'] ?? 0);
    $status = trim($data['status'] ?? '');
    $rejectReason = trim($data['reject_reason'] ?? '');

    if ($userId <= 0 || !in_array($status, ['approved', 'rejected'], true)) {
        json_error('参数错误');
    }

    if ($status === 'rejected' && $rejectReason === '') {
        json_error('驳回请填写原因');
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare('UPDATE user_verify SET status = ?, reject_reason = ? WHERE user_id = ?');
        $stmt->execute([$status, $status === 'rejected' ? $rejectReason : null, $userId]);

        $stmt = $pdo->prepare('UPDATE users SET realname_status = ? WHERE id = ?');
        $stmt->execute([$status, $userId]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_error('审核失败：' . $e->getMessage());
    }

    log_operation('verify', 'review', $userId, ['status' => $status, 'reject_reason' => $rejectReason], $admin);
    json_success(null, '审核完成');
}

function admin_banks_list(): void
{
    require_admin();

    if (table_exists('user_payout_accounts')) {
        $keyword = trim($_GET['keyword'] ?? '');
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = max(1, min(100, (int) ($_GET['limit'] ?? 15)));
        $offset = ($page - 1) * $limit;

        $where = ' WHERE 1=1';
        $params = [];
        if ($keyword !== '') {
            $where .= ' AND (u.mobile LIKE ? OR u.name LIKE ? OR p.account_name LIKE ? OR p.bank_name LIKE ? OR p.account_no LIKE ? OR p.wechat_id LIKE ?)';
            for ($i = 0; $i < 6; $i++) {
                $params[] = "%{$keyword}%";
            }
        }

        $countStmt = db()->prepare('SELECT COUNT(*) c FROM user_payout_accounts p LEFT JOIN users u ON u.id = p.user_id' . $where);
        $countStmt->execute($params);
        $count = (int) $countStmt->fetch()['c'];

        $sql = "SELECT p.*, u.name AS user_name, u.mobile
                FROM user_payout_accounts p
                LEFT JOIN users u ON u.id = p.user_id
                {$where}
                ORDER BY p.is_default DESC, p.id DESC LIMIT {$offset}, {$limit}";
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['bank_card_masked'] = ($row['type'] ?? '') === 'bank' ? mask_bank_card($row['account_no'] ?? '') : '';
            $row['bank_card_no'] = ($row['type'] ?? '') === 'bank' ? ($row['account_no'] ?? '') : '';
        }
        unset($row);

        layui_table($rows, $count);
    }

    $keyword = trim($_GET['keyword'] ?? '');
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $limit = max(1, min(100, (int) ($_GET['limit'] ?? 15)));
    $offset = ($page - 1) * $limit;

    $where = ' WHERE 1=1';
    $params = [];

    if ($keyword !== '') {
        $where .= ' AND (u.mobile LIKE ? OR u.name LIKE ? OR b.bank_name LIKE ?)';
        $params[] = "%{$keyword}%";
        $params[] = "%{$keyword}%";
        $params[] = "%{$keyword}%";
    }

    $countStmt = db()->prepare('SELECT COUNT(*) c FROM user_bank_accounts b LEFT JOIN users u ON u.id = b.user_id' . $where);
    $countStmt->execute($params);
    $count = (int) $countStmt->fetch()['c'];

    $sql = "SELECT b.id, b.user_id, u.name AS user_name, u.mobile, b.account_name, b.bank_name, b.bank_branch, b.bank_card_no, b.reserved_mobile, b.status, b.created_at
            FROM user_bank_accounts b
            LEFT JOIN users u ON u.id = b.user_id
            {$where}
            ORDER BY b.id DESC LIMIT {$offset}, {$limit}";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['bank_card_masked'] = mask_bank_card($row['bank_card_no']);
        unset($row['bank_card_no']);
    }

    layui_table($rows, $count);
}

function admin_quotes_list(): void
{
    require_admin();
    $stmt = db()->query('SELECT id, name, category_name, today_price, yesterday_price, change_amount, is_show, sort_order, remark, status, updated_at, created_at FROM quote_categories ORDER BY sort_order ASC, id DESC');
    json_success($stmt->fetchAll());
}

function admin_quote_save(): void
{
    $admin = require_admin();
    $data = request_data();

    $id = (int) ($data['id'] ?? 0);
    $name = trim($data['name'] ?? '');
    $categoryName = trim($data['category_name'] ?? '');
    $todayPrice = (float) ($data['today_price'] ?? 0);
    $yesterdayPrice = (float) ($data['yesterday_price'] ?? 0);
    $isShow = (int) ($data['is_show'] ?? 1);
    $sortOrder = (int) ($data['sort_order'] ?? 0);
    $remark = trim($data['remark'] ?? '');
    $status = (int) ($data['status'] ?? 1);

    if ($name === '' || $categoryName === '') {
        json_error('名称和分类不能为空');
    }

    $changeAmount = round($todayPrice - $yesterdayPrice, 2);
    $pdo = db();

    if ($id > 0) {
        $stmt = $pdo->prepare('UPDATE quote_categories SET name = ?, category_name = ?, today_price = ?, yesterday_price = ?, change_amount = ?, is_show = ?, sort_order = ?, remark = ?, status = ? WHERE id = ?');
        $stmt->execute([$name, $categoryName, $todayPrice, $yesterdayPrice, $changeAmount, $isShow, $sortOrder, $remark ?: null, $status, $id]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO quote_categories (name, category_name, today_price, yesterday_price, change_amount, is_show, sort_order, remark, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$name, $categoryName, $todayPrice, $yesterdayPrice, $changeAmount, $isShow, $sortOrder, $remark ?: null, $status]);
        $id = (int) $pdo->lastInsertId();
    }

    $logStmt = $pdo->prepare('SELECT id FROM quote_price_logs WHERE category_id = ? AND price_date = CURDATE() LIMIT 1');
    $logStmt->execute([$id]);
    $todayLog = $logStmt->fetch();

    if ($todayLog) {
        $stmt = $pdo->prepare('UPDATE quote_price_logs SET price = ?, remark = ? WHERE id = ?');
        $stmt->execute([$todayPrice, $remark ?: null, $todayLog['id']]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO quote_price_logs (category_id, price, price_date, remark) VALUES (?, ?, CURDATE(), ?)');
        $stmt->execute([$id, $todayPrice, $remark ?: null]);
    }

    log_operation('quotes', $id > 0 && !empty($data['id']) ? 'update' : 'create', $id, $data, $admin);
    json_success(null, '保存成功');
}

function admin_quote_delete(): void
{
    $admin = require_admin(true);
    $data = request_data();
    $id = (int) ($data['id'] ?? 0);
    if ($id <= 0) {
        json_error('参数错误');
    }

    $stmt = db()->prepare('DELETE FROM quote_categories WHERE id = ?');
    $stmt->execute([$id]);
    log_operation('quotes', 'delete', $id, [], $admin);

    json_success(null, '删除成功');
}

function admin_quote_history(): void
{
    require_admin();
    $categoryId = (int) ($_GET['category_id'] ?? 0);
    if ($categoryId <= 0) {
        json_error('参数错误');
    }

    $stmt = db()->prepare('SELECT id, category_id, price, price_date, remark, created_at FROM quote_price_logs WHERE category_id = ? ORDER BY price_date DESC, id DESC LIMIT 120');
    $stmt->execute([$categoryId]);
    json_success($stmt->fetchAll());
}

function admin_orders_list(): void
{
    require_admin();
    ensure_orders_inbound_columns();
    $keyword = trim($_GET['keyword'] ?? '');
    $status = trim($_GET['status'] ?? '');
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $limit = max(1, min(100, (int) ($_GET['limit'] ?? 20)));
    $offset = ($page - 1) * $limit;

    $where = ' WHERE 1=1';
    $params = [];

    if ($keyword !== '') {
        $where .= ' AND (o.order_no LIKE ? OR u.mobile LIKE ? OR u.name LIKE ? OR o.express_no LIKE ?)';
        $params[] = "%{$keyword}%";
        $params[] = "%{$keyword}%";
        $params[] = "%{$keyword}%";
        $params[] = "%{$keyword}%";
    }

    if ($status !== '') {
        $where .= ' AND o.status = ?';
        $params[] = $status;
    }

    $countStmt = db()->prepare('SELECT COUNT(*) c FROM orders o LEFT JOIN users u ON u.id = o.user_id' . $where);
    $countStmt->execute($params);
    $count = (int) $countStmt->fetch()['c'];

    $sql = "SELECT o.id, o.order_no, o.user_id, u.name AS user_name, u.mobile, o.product_name_snapshot, o.quantity, o.unit_price_snapshot,
                   o.estimated_amount, o.final_amount, o.express_company, o.express_no, o.status, o.is_storage, o.created_at, o.updated_at,
                   o.inbound_remark, o.inbound_checked_at, o.inventory_status
            FROM orders o
            LEFT JOIN users u ON u.id = o.user_id
            {$where}
            ORDER BY o.id DESC LIMIT {$offset}, {$limit}";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['status_text'] = fetch_order_status_map()[$row['status']] ?? $row['status'];
        $row['delivery_method'] = detect_order_delivery_method($row);
        $row['delivery_method_text'] = detect_order_delivery_method_text($row);
    }

    layui_table($rows, $count);
}

function admin_order_detail(): void
{
    require_admin();
    ensure_orders_inbound_columns();
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        json_error('参数错误');
    }

    $stmt = db()->prepare('SELECT o.*, u.name AS user_name, u.mobile, u.id_card, u.realname_status
                           FROM orders o
                           LEFT JOIN users u ON u.id = o.user_id
                           WHERE o.id = ? LIMIT 1');
    $stmt->execute([$id]);
    $order = $stmt->fetch();

    if (!$order) {
        json_error('报单不存在');
    }

    $order['image_urls'] = $order['image_urls'] ? json_decode($order['image_urls'], true) : [];
    $order['status_text'] = fetch_order_status_map()[$order['status']] ?? $order['status'];
    $order['delivery_method'] = detect_order_delivery_method($order);
    $order['delivery_method_text'] = detect_order_delivery_method_text($order);

    $bank = fetch_user_primary_payout((int) $order['user_id']);
    $payoutAccounts = fetch_user_payout_accounts((int) $order['user_id']);

    $order['inbound_image_urls'] = $order['inbound_image_urls'] ? json_decode($order['inbound_image_urls'], true) : [];

    $logsStmt = db()->prepare('SELECT old_status, new_status, operator_type, operator_id, remark, created_at FROM order_logs WHERE order_id = ? ORDER BY id ASC');
    $logsStmt->execute([$id]);

    $paymentStmt = db()->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1');
    $paymentStmt->execute([$id]);

    json_success([
        'order' => $order,
        'bank' => $bank,
        'payout_accounts' => $payoutAccounts,
        'logs' => $logsStmt->fetchAll(),
        'payment' => $paymentStmt->fetch(),
    ]);
}

function admin_order_update(): void
{
    $admin = require_admin();
    ensure_orders_inbound_columns();
    $data = request_data();

    $id = (int) ($data['id'] ?? 0);
    $newStatus = trim($data['status'] ?? '');
    $finalAmount = $data['final_amount'] ?? null;
    $remark = trim($data['remark'] ?? '');
    $inboundRemark = trim($data['inbound_remark'] ?? '');
    $inboundImageUrls = $data['inbound_image_urls'] ?? [];
    $inventoryStatus = trim($data['inventory_status'] ?? '');

    if ($id <= 0 || $newStatus === '') {
        json_error('参数错误');
    }

    $stmt = db()->prepare('SELECT id, status, quote_category_id, quantity, unit_price_snapshot, final_amount, inbound_remark, inbound_image_urls, inbound_checked_at, inventory_status FROM orders WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $order = $stmt->fetch();
    if (!$order) {
        json_error('报单不存在');
    }

    if (!in_array($newStatus, ['pending_review', 'stored', 'qc_done', 'completed', 'cancelled'], true)) {
        json_error('状态值非法');
    }

    if (!can_transition_status($order['status'], $newStatus)) {
        json_error('状态流转不允许：' . ($order['status']) . ' -> ' . $newStatus);
    }

    if ($finalAmount !== null && $finalAmount !== '') {
        $finalAmount = round((float) $finalAmount, 2);
    } else {
        $finalAmount = $newStatus === 'completed' ? ($order['final_amount'] ?: null) : $order['final_amount'];
    }

    if ($newStatus === 'cancelled' && $remark === '') {
        json_error('驳回必须填写原因');
    }

    if ($newStatus === 'qc_done') {
        if ($inboundRemark === '') {
            json_error('请填写到货备注，反馈给客户');
        }
        if ($inventoryStatus === '') {
            json_error('请填写库存情况');
        }
    }

    if (is_string($inboundImageUrls)) {
        $decoded = json_decode($inboundImageUrls, true);
        if (is_array($decoded)) {
            $inboundImageUrls = $decoded;
        } else {
            $inboundImageUrls = array_filter(array_map('trim', explode(',', $inboundImageUrls)));
        }
    }
    if (!is_array($inboundImageUrls)) {
        $inboundImageUrls = [];
    }

    if ($newStatus === 'completed' && ($finalAmount === null || $finalAmount === '')) {
        $amountStmt = db()->prepare('SELECT estimated_amount FROM orders WHERE id = ? LIMIT 1');
        $amountStmt->execute([$id]);
        $estimated = $amountStmt->fetch()['estimated_amount'] ?? null;
        $finalAmount = $estimated !== null ? round((float) $estimated, 2) : null;
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $isInboundDone = $newStatus === 'qc_done';
        $isWaitingPayment = $newStatus === 'completed';
        $nextInboundRemark = $inboundRemark !== '' ? $inboundRemark : ($isWaitingPayment ? ($order['inbound_remark'] ?: null) : null);
        $nextInboundImages = $inboundImageUrls ? json_encode(array_values($inboundImageUrls), JSON_UNESCAPED_UNICODE) : ($isWaitingPayment ? ($order['inbound_image_urls'] ?: null) : null);
        $nextInboundCheckedAt = ($isInboundDone || $isWaitingPayment) ? date('Y-m-d H:i:s') : null;
        $nextInventoryStatus = $inventoryStatus !== '' ? $inventoryStatus : ($isWaitingPayment ? ($order['inventory_status'] ?: null) : null);

        $stmt = $pdo->prepare('UPDATE orders SET status = ?, final_amount = ?, inbound_remark = ?, inbound_image_urls = ?, inbound_checked_at = ?, inventory_status = ?, updated_at = NOW() WHERE id = ?');
        $stmt->execute([
            $newStatus,
            $finalAmount,
            $nextInboundRemark,
            $nextInboundImages,
            $nextInboundCheckedAt,
            $nextInventoryStatus,
            $id
        ]);

        $logStmt = $pdo->prepare('INSERT INTO order_logs (order_id, old_status, new_status, operator_id, operator_type, remark) VALUES (?, ?, ?, ?, ?, ?)');
        $logStmt->execute([$id, $order['status'], $newStatus, $admin['id'], 'admin', $remark ?: ($inboundRemark ?: null)]);

        if ($newStatus === 'completed') {
            $payStmt = $pdo->prepare('SELECT id FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1');
            $payStmt->execute([$id]);
            $pay = $payStmt->fetch();

            if ($pay) {
                $upPay = $pdo->prepare('UPDATE payments SET should_amount = ?, actual_amount = IFNULL(actual_amount, ?), status = ? WHERE id = ?');
                $upPay->execute([$finalAmount, $finalAmount, 'pending', $pay['id']]);
            } else {
                $orderStmt = $pdo->prepare('SELECT user_id FROM orders WHERE id = ? LIMIT 1');
                $orderStmt->execute([$id]);
                $userId = (int) ($orderStmt->fetch()['user_id'] ?? 0);
                $insertPay = $pdo->prepare('INSERT INTO payments (payment_no, order_id, user_id, should_amount, actual_amount, payment_method, payment_time, status, remark) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $insertPay->execute([
                    generate_no('FK'),
                    $id,
                    $userId,
                    $finalAmount,
                    $finalAmount,
                    'bank_transfer',
                    null,
                    'pending',
                    '审核打款完成，等待打款',
                ]);
            }
        }

        if ($order['status'] !== 'qc_done' && $newStatus === 'qc_done') {
            $existsStmt = $pdo->prepare("SELECT id FROM inventory_transactions WHERE order_id = ? AND trans_type = 'in' AND source = 'order' LIMIT 1");
            $existsStmt->execute([$id]);
            if (!$existsStmt->fetch()) {
                create_inventory_transaction(
                    (int) $order['quote_category_id'],
                    'in',
                    (int) $order['quantity'],
                    round((float) ($order['unit_price_snapshot'] ?? 0), 2),
                    $id,
                    'order',
                    (int) $admin['id'],
                    'admin',
                    $inboundRemark !== '' ? $inboundRemark : '报单入库自动增加库存'
                );
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_error('更新失败：' . $e->getMessage());
    }

    log_operation('orders', 'update_status', $id, ['from' => $order['status'], 'to' => $newStatus, 'final_amount' => $finalAmount], $admin);
    json_success(null, '状态更新成功');
}

function admin_inventory_summary(): void
{
    require_admin();
    ensure_inventory_tables();

    $keyword = trim($_GET['keyword'] ?? '');
    $params = [];
    $where = '';
    if ($keyword !== '') {
        $where = ' WHERE (q.name LIKE ? OR q.category_name LIKE ?)';
        $params[] = "%{$keyword}%";
        $params[] = "%{$keyword}%";
    }

    $sql = "SELECT q.id, q.name, q.category_name,
                   IFNULL(SUM(CASE WHEN t.trans_type = 'in' THEN t.quantity ELSE -t.quantity END), 0) AS stock_qty,
                   IFNULL(SUM(CASE WHEN t.trans_type = 'in' THEN t.cost_amount ELSE -t.cost_amount END), 0) AS stock_amount,
                   MAX(t.created_at) AS last_trans_at
            FROM quote_categories q
            LEFT JOIN inventory_transactions t ON t.quote_category_id = q.id
            {$where}
            GROUP BY q.id, q.name, q.category_name
            ORDER BY stock_qty DESC, q.sort_order ASC, q.id ASC";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    json_success($stmt->fetchAll());
}

function admin_inventory_logs(): void
{
    require_admin();
    ensure_inventory_tables();

    $categoryId = (int) ($_GET['quote_category_id'] ?? 0);
    $params = [];
    $where = ' WHERE 1=1';
    if ($categoryId > 0) {
        $where .= ' AND t.quote_category_id = ?';
        $params[] = $categoryId;
    }

    $stmt = db()->prepare("SELECT t.*, q.name AS category_name, o.order_no
                           FROM inventory_transactions t
                           LEFT JOIN quote_categories q ON q.id = t.quote_category_id
                           LEFT JOIN orders o ON o.id = t.order_id
                           {$where}
                           ORDER BY t.id DESC LIMIT 200");
    $stmt->execute($params);
    json_success($stmt->fetchAll());
}

function admin_inventory_save(): void
{
    $admin = require_admin();
    ensure_inventory_tables();
    $data = request_data();

    $quoteCategoryId = (int) ($data['quote_category_id'] ?? 0);
    $transType = trim((string) ($data['trans_type'] ?? 'in'));
    $quantity = (int) ($data['quantity'] ?? 0);
    $unitPrice = round((float) ($data['unit_price'] ?? 0), 2);
    $remark = trim((string) ($data['remark'] ?? ''));

    if ($quoteCategoryId <= 0 || $quantity <= 0 || !in_array($transType, ['in', 'out'], true)) {
        json_error('参数错误');
    }
    if ($unitPrice < 0) {
        json_error('价格不能小于 0');
    }

    $categoryStmt = db()->prepare('SELECT id FROM quote_categories WHERE id = ? LIMIT 1');
    $categoryStmt->execute([$quoteCategoryId]);
    if (!$categoryStmt->fetch()) {
        json_error('品类不存在');
    }

    $snapshot = fetch_inventory_snapshot($quoteCategoryId);
    $currentQty = (int) $snapshot['qty'];
    if ($transType === 'out' && $currentQty < $quantity) {
        json_error('库存不足，当前库存：' . $currentQty);
    }
    if ($unitPrice <= 0) {
        json_error($transType === 'in' ? '请填写入库价格' : '请填写出库价格');
    }

    $transactionId = create_inventory_transaction(
        $quoteCategoryId,
        $transType,
        $quantity,
        $unitPrice,
        null,
        'manual',
        (int) $admin['id'],
        'admin',
        $remark !== '' ? $remark : ($transType === 'in' ? '后台手动入库' : '后台手动出库')
    );

    log_operation('inventory', $transType === 'in' ? 'manual_in' : 'manual_out', $quoteCategoryId, [
        'quote_category_id' => $quoteCategoryId,
        'trans_type' => $transType,
        'quantity' => $quantity,
        'remark' => $remark,
    ], $admin);

    json_success([
        'transaction_id' => $transactionId,
        'trans_type' => $transType,
        'quote_category_id' => $quoteCategoryId,
    ], $transType === 'in' ? '手动入库成功' : '手动出库成功');
}

function admin_wechat_registry_list(): void
{
    require_admin();
    ensure_wechat_registry_table();

    $keyword = trim((string) ($_GET['keyword'] ?? ''));
    $where = ' WHERE 1=1';
    $params = [];
    if ($keyword !== '') {
        $where .= ' AND (mobile LIKE ? OR wechat_id LIKE ? OR remark LIKE ?)';
        $params[] = "%{$keyword}%";
        $params[] = "%{$keyword}%";
        $params[] = "%{$keyword}%";
    }

    $stmt = db()->prepare("
        SELECT id, wechat_id, mobile, remark, admin_id, created_at, updated_at
        FROM wechat_mobile_registry
        {$where}
        ORDER BY updated_at DESC, id DESC
        LIMIT 500
    ");
    $stmt->execute($params);
    json_success($stmt->fetchAll());
}

function admin_wechat_registry_save(): void
{
    $admin = require_admin();
    ensure_wechat_registry_table();
    $data = request_data();

    $wechatId = trim((string) ($data['wechat_id'] ?? ''));
    $remark = trim((string) ($data['remark'] ?? ''));
    $mobileText = trim((string) ($data['mobiles'] ?? ''));

    if ($wechatId === '' || $mobileText === '') {
        json_error('请填写微信号和手机号列表');
    }

    $mobiles = normalize_wechat_registry_mobiles($mobileText);
    save_wechat_registry_entries($wechatId, $remark, $mobiles, (int) ($admin['id'] ?? 0));

    log_operation('wechat_registry', 'batch_save', null, [
        'wechat_id' => $wechatId,
        'count' => count($mobiles),
        'remark' => $remark,
    ], $admin);

    json_success([
        'count' => count($mobiles),
        'wechat_id' => $wechatId,
    ], '登记成功');
}

function admin_wechat_registry_export(): void
{
    require_admin();
    ensure_wechat_registry_table();

    $keyword = trim((string) ($_GET['keyword'] ?? ''));
    $where = ' WHERE 1=1';
    $params = [];
    if ($keyword !== '') {
        $where .= ' AND (mobile LIKE ? OR wechat_id LIKE ? OR remark LIKE ?)';
        $params[] = "%{$keyword}%";
        $params[] = "%{$keyword}%";
        $params[] = "%{$keyword}%";
    }

    $stmt = db()->prepare("
        SELECT id, mobile, wechat_id, remark, created_at, updated_at
        FROM wechat_mobile_registry
        {$where}
        ORDER BY updated_at DESC, id DESC
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="wechat_registry_' . date('Ymd_His') . '.csv"');
    echo "\xEF\xBB\xBF";
    $fp = fopen('php://output', 'w');
    fputcsv($fp, ['ID', '手机号', '微信号', '备注', '登记时间', '更新时间']);
    foreach ($rows as $row) {
        fputcsv($fp, [
            $row['id'],
            $row['mobile'],
            $row['wechat_id'],
            $row['remark'] ?? '',
            $row['created_at'] ?? '',
            $row['updated_at'] ?? '',
        ]);
    }
    fclose($fp);
    exit;
}

function admin_wechat_registry_delete(): void
{
    $admin = require_admin();
    ensure_wechat_registry_table();
    $id = (int) (request_data()['id'] ?? 0);
    if ($id <= 0) {
        json_error('参数错误');
    }

    $stmt = db()->prepare('DELETE FROM wechat_mobile_registry WHERE id = ?');
    $stmt->execute([$id]);

    log_operation('wechat_registry', 'delete', $id, [], $admin);
    json_success(null, '已删除');
}

function normalize_wechat_registry_mobiles(string $mobileText): array
{
    $lines = preg_split('/\r\n|\r|\n/', $mobileText) ?: [];
    $mobiles = [];
    foreach ($lines as $line) {
        $mobile = trim($line);
        if ($mobile === '') {
            continue;
        }
        if (!valid_mobile($mobile)) {
            json_error('手机号格式错误：' . $mobile);
        }
        $mobiles[$mobile] = $mobile;
    }

    if (!$mobiles) {
        json_error('请至少填写一个手机号');
    }

    return array_values($mobiles);
}

function save_wechat_registry_entries(string $wechatId, string $remark, array $mobiles, ?int $adminId = null): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("
            INSERT INTO wechat_mobile_registry (wechat_id, mobile, remark, admin_id)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
              wechat_id = VALUES(wechat_id),
              remark = VALUES(remark),
              admin_id = VALUES(admin_id),
              updated_at = CURRENT_TIMESTAMP
        ");
        foreach ($mobiles as $mobile) {
            $stmt->execute([
                $wechatId,
                $mobile,
                $remark !== '' ? $remark : null,
                $adminId ?: null,
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function admin_addresses_list(): void
{
    require_admin();
    $stmt = db()->query('SELECT id, receiver_name, receiver_mobile, province, city, district, detail_address, remark, is_default, status, created_at, updated_at FROM addresses ORDER BY is_default DESC, id DESC');
    json_success($stmt->fetchAll());
}

function admin_address_save(): void
{
    $admin = require_admin();
    $data = request_data();

    $id = (int) ($data['id'] ?? 0);
    $receiverName = trim($data['receiver_name'] ?? '');
    $receiverMobile = trim($data['receiver_mobile'] ?? '');
    $province = trim($data['province'] ?? '');
    $city = trim($data['city'] ?? '');
    $district = trim($data['district'] ?? '');
    $detailAddress = trim($data['detail_address'] ?? '');
    $remark = trim($data['remark'] ?? '');
    $isDefault = (int) ($data['is_default'] ?? 0);
    $status = (int) ($data['status'] ?? 1);

    if ($receiverName === '' || !valid_mobile($receiverMobile) || $province === '' || $city === '' || $district === '' || $detailAddress === '') {
        json_error('请完整填写地址信息');
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        if ($isDefault === 1) {
            $pdo->exec('UPDATE addresses SET is_default = 0');
        }

        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE addresses SET receiver_name = ?, receiver_mobile = ?, province = ?, city = ?, district = ?, detail_address = ?, remark = ?, is_default = ?, status = ? WHERE id = ?');
            $stmt->execute([$receiverName, $receiverMobile, $province, $city, $district, $detailAddress, $remark ?: null, $isDefault, $status, $id]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO addresses (receiver_name, receiver_mobile, province, city, district, detail_address, remark, is_default, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$receiverName, $receiverMobile, $province, $city, $district, $detailAddress, $remark ?: null, $isDefault, $status]);
            $id = (int) $pdo->lastInsertId();
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_error('保存失败：' . $e->getMessage());
    }

    log_operation('addresses', $id > 0 && !empty($data['id']) ? 'update' : 'create', $id, $data, $admin);
    json_success(null, '保存成功');
}

function admin_address_delete(): void
{
    $admin = require_admin(true);
    $data = request_data();
    $id = (int) ($data['id'] ?? 0);

    if ($id <= 0) {
        json_error('参数错误');
    }

    $stmt = db()->prepare('DELETE FROM addresses WHERE id = ?');
    $stmt->execute([$id]);

    log_operation('addresses', 'delete', $id, [], $admin);
    json_success(null, '删除成功');
}

function admin_address_set_default(): void
{
    $admin = require_admin();
    $data = request_data();
    $id = (int) ($data['id'] ?? 0);
    if ($id <= 0) {
        json_error('参数错误');
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $pdo->exec('UPDATE addresses SET is_default = 0');
        $stmt = $pdo->prepare('UPDATE addresses SET is_default = 1 WHERE id = ?');
        $stmt->execute([$id]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_error('设置失败：' . $e->getMessage());
    }

    log_operation('addresses', 'set_default', $id, [], $admin);
    json_success(null, '已设为默认地址');
}

function admin_payments_list(): void
{
    require_admin();

    $keyword = trim($_GET['keyword'] ?? '');
    $status = trim($_GET['status'] ?? '');
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $limit = max(1, min(100, (int) ($_GET['limit'] ?? 20)));
    $offset = ($page - 1) * $limit;

    $where = ' WHERE 1=1';
    $params = [];

    if ($keyword !== '') {
        $where .= ' AND (p.payment_no LIKE ? OR o.order_no LIKE ? OR u.mobile LIKE ? OR u.name LIKE ?)';
        $params[] = "%{$keyword}%";
        $params[] = "%{$keyword}%";
        $params[] = "%{$keyword}%";
        $params[] = "%{$keyword}%";
    }

    if ($status !== '') {
        $where .= ' AND p.status = ?';
        $params[] = $status;
    }

    $countStmt = db()->prepare('SELECT COUNT(*) c FROM payments p LEFT JOIN orders o ON o.id=p.order_id LEFT JOIN users u ON u.id=p.user_id' . $where);
    $countStmt->execute($params);
    $count = (int) $countStmt->fetch()['c'];

    $sql = "SELECT p.id, p.payment_no, p.order_id, o.order_no, o.status AS order_status, p.user_id, u.name AS user_name, u.mobile,
                   p.should_amount, p.actual_amount, p.payment_method, p.payment_time, p.status, p.remark, p.created_at
            FROM payments p
            LEFT JOIN orders o ON o.id = p.order_id
            LEFT JOIN users u ON u.id = p.user_id
            {$where}
            ORDER BY CASE p.status WHEN 'pending' THEN 0 WHEN 'failed' THEN 1 ELSE 2 END, p.id DESC LIMIT {$offset}, {$limit}";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $payout = fetch_user_primary_payout((int) $row['user_id']);
        $row['payout_type'] = $payout['type'] ?? '';
        $row['payout_type_text'] = $payout['payout_type_text'] ?? '';
        $row['account_name'] = $payout['account_name'] ?? '';
        $row['bank_name'] = $payout['bank_name'] ?? '';
        $row['bank_branch'] = $payout['bank_branch'] ?? '';
        $row['bank_card_no'] = $payout['bank_card_no'] ?? '';
        $row['bank_card_masked'] = $payout['bank_card_masked'] ?? '';
        $row['reserved_mobile'] = $payout['reserved_mobile'] ?? '';
        $row['account_no'] = $payout['account_no'] ?? '';
        $row['account_no_masked'] = $payout['account_no_masked'] ?? '';
        $row['wechat_id'] = $payout['wechat_id'] ?? '';
        $row['qr_image_url'] = $payout['qr_image_url'] ?? '';
        $row['order_status_text'] = fetch_order_status_map()[$row['order_status']] ?? ($row['order_status'] ?? '');
    }

    layui_table($rows, $count);
}

function admin_payment_save(): void
{
    $admin = require_admin();
    $data = request_data();

    $id = (int) ($data['id'] ?? 0);
    $orderId = (int) ($data['order_id'] ?? 0);
    $shouldAmount = round((float) ($data['should_amount'] ?? 0), 2);
    $actualAmount = round((float) ($data['actual_amount'] ?? 0), 2);
    $paymentMethod = trim($data['payment_method'] ?? 'bank_transfer');
    $paymentTime = trim($data['payment_time'] ?? '');
    $status = trim($data['status'] ?? 'pending');
    $remark = trim($data['remark'] ?? '');

    if ($orderId <= 0 || $shouldAmount < 0 || $actualAmount < 0) {
        json_error('参数错误');
    }

    if (!in_array($status, ['pending', 'paid', 'failed'], true)) {
        json_error('打款状态非法');
    }

    $orderStmt = db()->prepare('SELECT id, user_id, order_no, estimated_amount FROM orders WHERE id = ? LIMIT 1');
    $orderStmt->execute([$orderId]);
    $order = $orderStmt->fetch();
    if (!$order) {
        json_error('关联报单不存在');
    }

    if ($shouldAmount === 0.0) {
        $shouldAmount = (float) $order['estimated_amount'];
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE payments SET should_amount = ?, actual_amount = ?, payment_method = ?, payment_time = ?, status = ?, remark = ? WHERE id = ?');
            $stmt->execute([$shouldAmount, $actualAmount, $paymentMethod, $paymentTime ?: null, $status, $remark ?: null, $id]);
        } else {
            $paymentNo = generate_no('FK');
            $stmt = $pdo->prepare('INSERT INTO payments (payment_no, order_id, user_id, should_amount, actual_amount, payment_method, payment_time, status, remark) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$paymentNo, $orderId, $order['user_id'], $shouldAmount, $actualAmount, $paymentMethod, $paymentTime ?: null, $status, $remark ?: null]);
            $id = (int) $pdo->lastInsertId();
        }

        if ($status === 'paid') {
            $stmt = $pdo->prepare('UPDATE orders SET final_amount = ?, updated_at = NOW() WHERE id = ?');
            $stmt->execute([$actualAmount, $orderId]);

            $logStmt = $pdo->prepare('INSERT INTO order_logs (order_id, old_status, new_status, operator_id, operator_type, remark) VALUES (?, ?, ?, ?, ?, ?)');
            $logStmt->execute([$orderId, 'completed', 'completed', $admin['id'], 'admin', '打款完成']);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_error('保存失败：' . $e->getMessage());
    }

    log_operation('payments', $id > 0 && !empty($data['id']) ? 'update' : 'create', $id, $data, $admin);
    json_success(null, '保存成功');
}

function admin_payments_sync_waiting(): void
{
    $admin = require_admin();

    $stmt = db()->query("SELECT o.id, o.user_id, o.final_amount, o.estimated_amount
                         FROM orders o
                         LEFT JOIN payments p ON p.order_id = o.id
                         WHERE o.status = 'completed' AND p.id IS NULL
                         ORDER BY o.id ASC");
    $orders = $stmt->fetchAll();

    if (!$orders) {
        json_success(['created' => 0], '没有需要补建的等待打款单');
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $insertStmt = $pdo->prepare('INSERT INTO payments (payment_no, order_id, user_id, should_amount, actual_amount, payment_method, payment_time, status, remark) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($orders as $order) {
            $amount = round((float) ($order['final_amount'] ?: $order['estimated_amount']), 2);
            $insertStmt->execute([
                generate_no('FK'),
                $order['id'],
                $order['user_id'],
                $amount,
                $amount,
                'bank_transfer',
                null,
                'pending',
                '系统补建待打款记录',
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_error('补建失败：' . $e->getMessage());
    }

    log_operation('payments', 'sync_waiting', null, ['created' => count($orders)], $admin);
    json_success(['created' => count($orders)], '已补建 ' . count($orders) . ' 条待打款记录');
}

function admin_settings_list(): void
{
    require_admin();
    $stmt = db()->query('SELECT `key`, `value`, remark, updated_at FROM system_settings ORDER BY id ASC');
    json_success($stmt->fetchAll());
}

function admin_settings_save(): void
{
    $admin = require_admin(true);
    $data = request_data();

    $key = trim($data['key'] ?? '');
    $value = (string) ($data['value'] ?? '');

    if ($key === '') {
        json_error('key 不能为空');
    }

    $stmt = db()->prepare('INSERT INTO system_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
    $stmt->execute([$key, $value]);

    log_operation('settings', 'save', null, ['key' => $key, 'value' => $value], $admin);
    json_success(null, '设置已保存');
}
