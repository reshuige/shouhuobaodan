<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

define('BASE_PATH', dirname(__DIR__));

$configPath = BASE_PATH . '/config/config.php';
if (!is_file($configPath)) {
    die('Missing config/config.php. Copy config/config.example.php to config/config.php first.');
}

$GLOBALS['config'] = require $configPath;

date_default_timezone_set($GLOBALS['config']['app']['timezone'] ?? 'Asia/Shanghai');

function config(string $path = '', $default = null)
{
    $config = $GLOBALS['config'] ?? [];
    if ($path === '') {
        return $config;
    }

    $segments = explode('.', $path);
    $value = $config;

    foreach ($segments as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }

    return $value;
}

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $db = config('db');
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $db['host'],
        $db['port'],
        $db['dbname'],
        $db['charset']
    );

    $pdo = new PDO($dsn, $db['username'], $db['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function table_exists(string $table): bool
{
    static $cache = [];
    if (array_key_exists($table, $cache)) {
        return (bool) $cache[$table];
    }

    try {
        $stmt = db()->prepare("
            SELECT COUNT(*)
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
        ");
        $stmt->execute([$table]);
        $cache[$table] = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        $cache[$table] = false;
    }

    return (bool) $cache[$table];
}

function column_exists(string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (array_key_exists($key, $cache)) {
        return (bool) $cache[$key];
    }

    try {
        $stmt = db()->prepare("
            SELECT COUNT(*) 
            FROM information_schema.COLUMNS 
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
        ");
        $stmt->execute([$table, $column]);
        $cache[$key] = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        $cache[$key] = false;
    }

    return (bool) $cache[$key];
}

function json_success($data = null, string $msg = 'ok'): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['code' => 0, 'msg' => $msg, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

function json_error(string $msg = 'error', int $code = 1, int $httpStatus = 200): void
{
    http_response_code($httpStatus);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['code' => $code, 'msg' => $msg, 'data' => null], JSON_UNESCAPED_UNICODE);
    exit;
}

function layui_table(array $rows, int $count): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['code' => 0, 'msg' => '', 'count' => $count, 'data' => $rows], JSON_UNESCAPED_UNICODE);
    exit;
}

function request_data(): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);
        $cached = is_array($data) ? $data : [];
        return $cached;
    }

    if ($_POST) {
        $cached = $_POST;
        return $cached;
    }

    $raw = file_get_contents('php://input');
    if (!$raw) {
        $cached = [];
        return $cached;
    }

    parse_str($raw, $parsed);
    $cached = is_array($parsed) ? $parsed : [];
    return $cached;
}

function input(string $key, $default = null)
{
    if (array_key_exists($key, $_GET)) {
        return $_GET[$key];
    }

    $data = request_data();
    return $data[$key] ?? $default;
}

function require_user(): array
{
    $uid = $_SESSION['user_id'] ?? 0;
    if (!$uid) {
        json_error('请先登录', 401);
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$uid]);
    $user = $stmt->fetch();

    if (!$user || (int) $user['status'] !== 1) {
        unset($_SESSION['user_id']);
        json_error('账号不可用，请联系管理员', 403);
    }

    return $user;
}

function require_admin(bool $superOnly = false): array
{
    $aid = $_SESSION['admin_id'] ?? 0;
    if (!$aid) {
        json_error('请先登录后台', 401);
    }

    $stmt = db()->prepare('SELECT * FROM admins WHERE id = ? LIMIT 1');
    $stmt->execute([$aid]);
    $admin = $stmt->fetch();

    if (!$admin || (int) $admin['status'] !== 1) {
        unset($_SESSION['admin_id']);
        json_error('管理员账号不可用', 403);
    }

    if ($superOnly && $admin['role'] !== 'super') {
        json_error('仅超级管理员可操作', 403);
    }

    return $admin;
}

function generate_no(string $prefix): string
{
    return $prefix . date('YmdHis') . random_int(1000, 9999);
}

function mask_id_card(?string $idCard): string
{
    if (!$idCard) {
        return '';
    }
    $len = mb_strlen($idCard);
    if ($len <= 8) {
        return str_repeat('*', max($len - 2, 0)) . mb_substr($idCard, -2);
    }
    return mb_substr($idCard, 0, 4) . str_repeat('*', $len - 8) . mb_substr($idCard, -4);
}

function mask_bank_card(?string $cardNo): string
{
    if (!$cardNo) {
        return '';
    }
    $len = mb_strlen($cardNo);
    if ($len <= 8) {
        return str_repeat('*', max($len - 2, 0)) . mb_substr($cardNo, -2);
    }
    return mb_substr($cardNo, 0, 4) . str_repeat('*', $len - 8) . mb_substr($cardNo, -4);
}

function valid_mobile(string $mobile): bool
{
    return (bool) preg_match('/^1\d{10}$/', $mobile);
}

function valid_id_card(string $idCard): bool
{
    return (bool) preg_match('/^(\d{15}|\d{17}[\dXx])$/', $idCard);
}

function get_client_ip(): string
{
    foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'] as $key) {
        if (!empty($_SERVER[$key])) {
            return explode(',', $_SERVER[$key])[0];
        }
    }
    return '0.0.0.0';
}

function log_login(string $userType, int $userId): void
{
    $stmt = db()->prepare('INSERT INTO login_logs (user_type, user_id, ip, user_agent) VALUES (?, ?, ?, ?)');
    $stmt->execute([
        $userType,
        $userId,
        get_client_ip(),
        substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
    ]);
}

function log_operation(string $module, string $action, ?int $targetId, array $detail, ?array $admin = null): void
{
    $operatorId = $admin['id'] ?? ($_SESSION['admin_id'] ?? null);
    $stmt = db()->prepare('INSERT INTO operation_logs (operator_type, operator_id, module, action, target_id, detail) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        'admin',
        $operatorId,
        $module,
        $action,
        $targetId,
        json_encode($detail, JSON_UNESCAPED_UNICODE),
    ]);
}

function get_setting(string $key, $default = null)
{
    $stmt = db()->prepare('SELECT `value` FROM system_settings WHERE `key` = ? LIMIT 1');
    $stmt->execute([$key]);
    $row = $stmt->fetch();

    return $row ? $row['value'] : $default;
}

function ensure_order_eligible(array $user): void
{
    if (!$user['mobile'] || !$user['name'] || !$user['id_card']) {
        json_error('请先完善基本资料');
    }

    if ($user['realname_status'] !== 'approved') {
        json_error('请先完成实名认证并通过审核');
    }

    ensure_payout_accounts_table();

    // Prefer new payout accounts table; fallback to legacy user_bank_accounts if not migrated yet.
    if (table_exists('user_payout_accounts')) {
        $stmt = db()->prepare("SELECT id FROM user_payout_accounts WHERE user_id = ? AND status = 1 AND ((account_no IS NOT NULL AND TRIM(account_no) <> '') OR (qr_image_url IS NOT NULL AND TRIM(qr_image_url) <> '') OR (wechat_id IS NOT NULL AND TRIM(wechat_id) <> '')) LIMIT 1");
        $stmt->execute([$user['id']]);
        if ($stmt->fetch()) {
            return;
        }
        json_error('请先完善收款账户信息');
    }

    $stmt = db()->prepare('SELECT id FROM user_bank_accounts WHERE user_id = ? AND status = 1 LIMIT 1');
    $stmt->execute([$user['id']]);
    if (!$stmt->fetch()) {
        json_error('请先完善收款账户信息');
    }
}

function ensure_payout_accounts_table(): void
{
    if (!table_exists('users')) {
        return;
    }

    if (!table_exists('user_payout_accounts')) {
        db()->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS user_payout_accounts (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  type ENUM('bank', 'alipay', 'wechat') NOT NULL DEFAULT 'bank',
  account_name VARCHAR(50) NULL,
  account_no VARCHAR(80) NULL,
  bank_name VARCHAR(100) NULL,
  bank_branch VARCHAR(120) NULL,
  reserved_mobile VARCHAR(20) NULL,
  wechat_id VARCHAR(60) NULL,
  qr_image_url VARCHAR(255) NULL,
  is_default TINYINT NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  status TINYINT NOT NULL DEFAULT 1,
  review_status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  review_remark VARCHAR(255) NULL,
  reviewed_at DATETIME NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_payout_user (user_id),
  INDEX idx_payout_default (user_id, is_default),
  INDEX idx_payout_type (user_id, type),
  CONSTRAINT fk_payout_user_id FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL);
    }

    $alterParts = [];
    if (!column_exists('user_payout_accounts', 'review_status')) {
        $alterParts[] = "ADD COLUMN review_status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending' AFTER status";
    }
    if (!column_exists('user_payout_accounts', 'review_remark')) {
        $alterParts[] = "ADD COLUMN review_remark VARCHAR(255) NULL AFTER review_status";
    }
    if (!column_exists('user_payout_accounts', 'reviewed_at')) {
        $alterParts[] = "ADD COLUMN reviewed_at DATETIME NULL AFTER review_remark";
    }
    if (!column_exists('user_payout_accounts', 'reviewed_by')) {
        $alterParts[] = "ADD COLUMN reviewed_by BIGINT UNSIGNED NULL AFTER reviewed_at";
    }

    if ($alterParts) {
        db()->exec('ALTER TABLE user_payout_accounts ' . implode(', ', $alterParts));
    }
}

function ensure_orders_inbound_columns(): void
{
    if (!table_exists('orders')) {
        return;
    }

    $alterParts = [];
    if (!column_exists('orders', 'inbound_remark')) {
        $alterParts[] = "ADD COLUMN inbound_remark VARCHAR(255) NULL AFTER remark";
    }
    if (!column_exists('orders', 'inbound_image_urls')) {
        $alterParts[] = "ADD COLUMN inbound_image_urls TEXT NULL AFTER inbound_remark";
    }
    if (!column_exists('orders', 'inbound_checked_at')) {
        $alterParts[] = "ADD COLUMN inbound_checked_at DATETIME NULL AFTER inbound_image_urls";
    }
    if (!column_exists('orders', 'inventory_status')) {
        $alterParts[] = "ADD COLUMN inventory_status VARCHAR(255) NULL AFTER inbound_checked_at";
    }

    if ($alterParts) {
        db()->exec('ALTER TABLE orders ' . implode(', ', $alterParts));
    }
}

function ensure_inventory_tables(): void
{
    if (!table_exists('quote_categories')) {
        return;
    }

    if (!table_exists('inventory_transactions')) {
        db()->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS inventory_transactions (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  quote_category_id BIGINT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NULL,
  trans_type ENUM('in', 'out') NOT NULL,
  quantity INT NOT NULL,
  before_qty INT NOT NULL DEFAULT 0,
  after_qty INT NOT NULL DEFAULT 0,
  unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  cost_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  profit_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  before_stock_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  after_stock_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  source ENUM('order', 'manual') NOT NULL DEFAULT 'manual',
  operator_id BIGINT UNSIGNED NULL,
  operator_type ENUM('admin', 'system') NOT NULL DEFAULT 'admin',
  remark VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_inventory_category (quote_category_id),
  INDEX idx_inventory_order (order_id),
  INDEX idx_inventory_created (created_at),
  CONSTRAINT fk_inventory_category_id FOREIGN KEY (quote_category_id) REFERENCES quote_categories (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL);
    }

    $alterParts = [];
    if (!column_exists('inventory_transactions', 'unit_price')) {
        $alterParts[] = "ADD COLUMN unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER after_qty";
    }
    if (!column_exists('inventory_transactions', 'total_amount')) {
        $alterParts[] = "ADD COLUMN total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER unit_price";
    }
    if (!column_exists('inventory_transactions', 'cost_amount')) {
        $alterParts[] = "ADD COLUMN cost_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER total_amount";
    }
    if (!column_exists('inventory_transactions', 'profit_amount')) {
        $alterParts[] = "ADD COLUMN profit_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER cost_amount";
    }
    if (!column_exists('inventory_transactions', 'before_stock_amount')) {
        $alterParts[] = "ADD COLUMN before_stock_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER profit_amount";
    }
    if (!column_exists('inventory_transactions', 'after_stock_amount')) {
        $alterParts[] = "ADD COLUMN after_stock_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER before_stock_amount";
    }

    if ($alterParts) {
        db()->exec('ALTER TABLE inventory_transactions ' . implode(', ', $alterParts));
    }
}

function ensure_wechat_registry_table(): void
{
    if (!table_exists('wechat_mobile_registry')) {
        db()->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS wechat_mobile_registry (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  wechat_id VARCHAR(80) NOT NULL,
  mobile VARCHAR(20) NOT NULL,
  remark VARCHAR(255) NULL,
  admin_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_wechat_mobile_registry_mobile (mobile),
  INDEX idx_wechat_mobile_registry_wechat (wechat_id),
  INDEX idx_wechat_mobile_registry_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL);
    }

    $alterParts = [];
    if (!column_exists('wechat_mobile_registry', 'remark')) {
        $alterParts[] = "ADD COLUMN remark VARCHAR(255) NULL AFTER mobile";
    }
    if (!column_exists('wechat_mobile_registry', 'admin_id')) {
        $alterParts[] = "ADD COLUMN admin_id BIGINT UNSIGNED NULL AFTER remark";
    }
    if ($alterParts) {
        db()->exec('ALTER TABLE wechat_mobile_registry ' . implode(', ', $alterParts));
    }
}

function fetch_inventory_current_qty(int $quoteCategoryId): int
{
    ensure_inventory_tables();
    if ($quoteCategoryId <= 0 || !table_exists('inventory_transactions')) {
        return 0;
    }

    $stmt = db()->prepare("
        SELECT IFNULL(SUM(CASE WHEN trans_type = 'in' THEN quantity ELSE -quantity END), 0) AS qty
        FROM inventory_transactions
        WHERE quote_category_id = ?
    ");
    $stmt->execute([$quoteCategoryId]);
    return (int) $stmt->fetchColumn();
}

function fetch_inventory_snapshot(int $quoteCategoryId): array
{
    ensure_inventory_tables();
    if ($quoteCategoryId <= 0 || !table_exists('inventory_transactions')) {
        return ['qty' => 0, 'stock_amount' => 0.0, 'avg_cost' => 0.0];
    }

    $stmt = db()->prepare("
        SELECT
          IFNULL(SUM(CASE WHEN trans_type = 'in' THEN quantity ELSE -quantity END), 0) AS qty,
          IFNULL(SUM(CASE WHEN trans_type = 'in' THEN cost_amount ELSE -cost_amount END), 0) AS stock_amount
        FROM inventory_transactions
        WHERE quote_category_id = ?
    ");
    $stmt->execute([$quoteCategoryId]);
    $row = $stmt->fetch() ?: [];
    $qty = (int) ($row['qty'] ?? 0);
    $stockAmount = round((float) ($row['stock_amount'] ?? 0), 2);
    $avgCost = $qty > 0 ? round($stockAmount / $qty, 2) : 0.0;

    return [
        'qty' => $qty,
        'stock_amount' => $stockAmount,
        'avg_cost' => $avgCost,
    ];
}

function create_inventory_transaction(
    int $quoteCategoryId,
    string $transType,
    int $quantity,
    float $unitPrice = 0.0,
    ?int $orderId = null,
    string $source = 'manual',
    ?int $operatorId = null,
    string $operatorType = 'admin',
    ?string $remark = null
): int {
    ensure_inventory_tables();
    if (!table_exists('inventory_transactions') || $quoteCategoryId <= 0 || $quantity <= 0) {
        return 0;
    }
    if (!in_array($transType, ['in', 'out'], true)) {
        return 0;
    }

    $snapshot = fetch_inventory_snapshot($quoteCategoryId);
    $beforeQty = (int) $snapshot['qty'];
    $beforeStockAmount = (float) $snapshot['stock_amount'];
    $avgCost = (float) $snapshot['avg_cost'];
    $unitPrice = round($unitPrice, 2);

    if ($transType === 'out' && $beforeQty < $quantity) {
        throw new RuntimeException('库存不足，无法出库');
    }

    if ($transType === 'in') {
        $totalAmount = round($unitPrice * $quantity, 2);
        $costAmount = $totalAmount;
        $profitAmount = 0.0;
        $afterQty = $beforeQty + $quantity;
        $afterStockAmount = round($beforeStockAmount + $costAmount, 2);
    } else {
        $totalAmount = round($unitPrice * $quantity, 2);
        $costAmount = round($avgCost * $quantity, 2);
        $profitAmount = round($totalAmount - $costAmount, 2);
        $afterQty = $beforeQty - $quantity;
        $afterStockAmount = round($beforeStockAmount - $costAmount, 2);
    }

    $stmt = db()->prepare('INSERT INTO inventory_transactions (quote_category_id, order_id, trans_type, quantity, before_qty, after_qty, unit_price, total_amount, cost_amount, profit_amount, before_stock_amount, after_stock_amount, source, operator_id, operator_type, remark) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $quoteCategoryId,
        $orderId,
        $transType,
        $quantity,
        $beforeQty,
        $afterQty,
        $unitPrice,
        $totalAmount,
        $costAmount,
        $profitAmount,
        $beforeStockAmount,
        $afterStockAmount,
        $source,
        $operatorId,
        $operatorType,
        $remark ?: null,
    ]);

    return (int) db()->lastInsertId();
}

function fetch_user_payout_accounts(int $userId): array
{
    if ($userId <= 0) {
        return [];
    }

    ensure_payout_accounts_table();

    if (table_exists('user_payout_accounts')) {
        $stmt = db()->prepare('SELECT * FROM user_payout_accounts WHERE user_id = ? AND status = 1 ORDER BY is_default DESC, sort_order ASC, id DESC');
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['account_no_masked'] = '';
            $row['payout_type_text'] = [
                'bank' => '银行卡',
                'alipay' => '支付宝',
                'wechat' => '微信',
            ][$row['type'] ?? 'bank'] ?? ($row['type'] ?? '收款方式');
            if (($row['type'] ?? '') === 'bank') {
                $row['account_no_masked'] = mask_bank_card($row['account_no'] ?? '');
            } elseif (!empty($row['account_no'])) {
                $value = (string) $row['account_no'];
                $row['account_no_masked'] = mb_substr($value, 0, 2) . '****' . mb_substr($value, -2);
            }
        }
        unset($row);
        if ($rows) {
            return $rows;
        }
    }

    if (!table_exists('user_bank_accounts')) {
        return [];
    }

    $stmt = db()->prepare('SELECT * FROM user_bank_accounts WHERE user_id = ? AND status = 1 ORDER BY id DESC');
    $stmt->execute([$userId]);
    $legacyRows = $stmt->fetchAll();

    return array_map(function (array $row): array {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'user_id' => (int) ($row['user_id'] ?? 0),
            'type' => 'bank',
            'payout_type_text' => '银行卡',
            'account_name' => $row['account_name'] ?? '',
            'account_no' => $row['bank_card_no'] ?? '',
            'account_no_masked' => mask_bank_card($row['bank_card_no'] ?? ''),
            'bank_name' => $row['bank_name'] ?? '',
            'bank_branch' => $row['bank_branch'] ?? '',
            'reserved_mobile' => $row['reserved_mobile'] ?? '',
            'wechat_id' => '',
            'qr_image_url' => '',
            'is_default' => 1,
            'status' => (int) ($row['status'] ?? 1),
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
        ];
    }, $legacyRows);
}

function fetch_user_primary_payout(int $userId): ?array
{
    $accounts = fetch_user_payout_accounts($userId);
    if (!$accounts) {
        return null;
    }

    $primary = $accounts[0];
    $primary['bank_card_no'] = ($primary['type'] ?? '') === 'bank' ? ($primary['account_no'] ?? '') : '';
    $primary['bank_card_masked'] = ($primary['type'] ?? '') === 'bank' ? mask_bank_card($primary['account_no'] ?? '') : '';
    $primary['payout_type_text'] = [
        'bank' => '银行卡',
        'alipay' => '支付宝',
        'wechat' => '微信',
    ][$primary['type'] ?? 'bank'] ?? ($primary['type'] ?? '收款方式');

    return $primary;
}

function count_user_payout_accounts(int $userId): int
{
    return count(fetch_user_payout_accounts($userId));
}

function fetch_order_status_map(): array
{
    return [
        'pending_review' => '待审核',
        'stored' => '入库审核',
        'qc_done' => '已经入库',
        'completed' => '等待打款',
        'cancelled' => '已驳回',
    ];
}

function detect_order_delivery_method(array $order): string
{
    if (!empty($order['is_storage'])) {
        return 'storage';
    }

    $expressCompany = trim((string) ($order['express_company'] ?? ''));
    if ($expressCompany === '预约上门') {
        return 'door';
    }

    return 'express';
}

function fetch_order_delivery_method_map(): array
{
    return [
        'express' => '快递报单',
        'door' => '预约上门',
        'storage' => '我要寄存',
    ];
}

function detect_order_delivery_method_text(array $order): string
{
    $method = detect_order_delivery_method($order);
    $map = fetch_order_delivery_method_map();
    return $map[$method] ?? $method;
}

function can_transition_status(string $old, string $new): bool
{
    if ($old === $new) {
        return true;
    }

    $allowed = [
        'pending_review' => ['stored', 'cancelled'],
        'stored' => ['qc_done', 'cancelled'],
        'qc_done' => ['completed', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    return in_array($new, $allowed[$old] ?? [], true);
}
