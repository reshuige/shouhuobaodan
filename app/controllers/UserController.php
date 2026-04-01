<?php

function user_auth_register(): void
{
    if (get_setting('enable_register', '1') !== '1') {
        json_error('当前已关闭注册');
    }

    $data = request_data();
    $mobile = trim($data['mobile'] ?? '');
    $verifyCode = trim($data['verify_code'] ?? '');
    $name = trim($data['name'] ?? '');
    $idCard = strtoupper(trim($data['id_card'] ?? ''));
    $password = (string) ($data['password'] ?? '');

    if (!valid_mobile($mobile)) {
        json_error('手机号格式不正确');
    }
    if ($verifyCode !== config('security.fake_sms_code', '123456')) {
        json_error('验证码错误（MVP固定验证码：123456）');
    }
    if ($name === '') {
        json_error('姓名必填');
    }
    if (!valid_id_card($idCard)) {
        json_error('身份证号格式不正确');
    }
    if (mb_strlen($password) < 6) {
        json_error('密码至少6位');
    }

    $pdo = db();
    $stmt = $pdo->prepare('SELECT id FROM users WHERE mobile = ? LIMIT 1');
    $stmt->execute([$mobile]);
    if ($stmt->fetch()) {
        json_error('手机号已注册');
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT INTO users (mobile, password, name, id_card, realname_status, status) VALUES (?, ?, ?, ?, ?, 1)');
        $stmt->execute([
            $mobile,
            password_hash($password, PASSWORD_DEFAULT),
            $name,
            $idCard,
            'pending',
        ]);

        $userId = (int) $pdo->lastInsertId();

        // Registration data is treated as the first real-name submission so it shows up in admin review immediately.
        $stmt = $pdo->prepare('INSERT INTO user_verify (user_id, real_name, id_card, status) VALUES (?, ?, ?, ?)');
        $stmt->execute([
            $userId,
            $name,
            $idCard,
            'pending',
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_error('注册失败：' . $e->getMessage());
    }

    $_SESSION['user_id'] = $userId;
    log_login('user', $userId);

    json_success(['user_id' => $userId], '注册成功');
}

function user_auth_login(): void
{
    $data = request_data();
    $mobile = trim($data['mobile'] ?? '');
    $password = (string) ($data['password'] ?? '');

    if (!valid_mobile($mobile) || $password === '') {
        json_error('手机号或密码不能为空');
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE mobile = ? LIMIT 1');
    $stmt->execute([$mobile]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password'])) {
        json_error('账号或密码错误');
    }
    if ((int) $user['status'] !== 1) {
        json_error('账号已被禁用');
    }

    $_SESSION['user_id'] = (int) $user['id'];
    log_login('user', (int) $user['id']);
    json_success(['user_id' => (int) $user['id']], '登录成功');
}

function user_auth_logout(): void
{
    unset($_SESSION['user_id']);
    json_success(null, '已退出登录');
}

function user_me(): void
{
    $user = require_user();

    $pdo = db();

    // New payout accounts (preferred)
    $payoutAccounts = [];
    $payoutDefault = null;
    if (table_exists('user_payout_accounts')) {
        $stmt = $pdo->prepare('SELECT * FROM user_payout_accounts WHERE user_id = ? AND status = 1 ORDER BY is_default DESC, sort_order ASC, id DESC');
        $stmt->execute([$user['id']]);
        $payoutAccounts = $stmt->fetchAll();
        if ($payoutAccounts) {
            $payoutDefault = $payoutAccounts[0];
        }
        foreach ($payoutAccounts as &$acc) {
            $acc['account_no_masked'] = '';
            $acc['payout_type_text'] = [
                'bank' => '银行卡',
                'alipay' => '支付宝',
                'wechat' => '微信',
            ][$acc['type'] ?? 'bank'] ?? ($acc['type'] ?? '收款方式');
            if (($acc['type'] ?? '') === 'bank') {
                $acc['account_no_masked'] = mask_bank_card($acc['account_no'] ?? '');
            } elseif (!empty($acc['account_no'])) {
                $value = (string) $acc['account_no'];
                $acc['account_no_masked'] = mb_substr($value, 0, 2) . '****' . mb_substr($value, -2);
            }
        }
        unset($acc);
    }

    // Compatibility payload for old pages: always expose the default payout method in `bank`.
    $bank = null;
    if ($payoutDefault) {
        $bank = [
            'id' => (int) $payoutDefault['id'],
            'type' => $payoutDefault['type'] ?? 'bank',
            'payout_type_text' => [
                'bank' => '银行卡',
                'alipay' => '支付宝',
                'wechat' => '微信',
            ][$payoutDefault['type'] ?? 'bank'] ?? ($payoutDefault['type'] ?? '收款方式'),
            'account_name' => $payoutDefault['account_name'] ?? '',
            'account_no' => $payoutDefault['account_no'] ?? '',
            'bank_name' => $payoutDefault['bank_name'] ?? '',
            'bank_branch' => $payoutDefault['bank_branch'] ?? '',
            'bank_card_no' => ($payoutDefault['type'] ?? '') === 'bank' ? ($payoutDefault['account_no'] ?? '') : '',
            'reserved_mobile' => $payoutDefault['reserved_mobile'] ?? '',
            'wechat_id' => $payoutDefault['wechat_id'] ?? '',
            'qr_image_url' => $payoutDefault['qr_image_url'] ?? '',
            'status' => (int) ($payoutDefault['status'] ?? 1),
            'created_at' => $payoutDefault['created_at'] ?? null,
            'updated_at' => $payoutDefault['updated_at'] ?? null,
        ];
        $bank['bank_card_masked'] = $bank['bank_card_no'] ? mask_bank_card($bank['bank_card_no']) : '';
        $bank['account_no_masked'] = $bank['bank_card_no']
            ? $bank['bank_card_masked']
            : (!empty($bank['account_no']) ? mb_substr((string) $bank['account_no'], 0, 2) . '****' . mb_substr((string) $bank['account_no'], -2) : '');
    } else {
        $bankStmt = $pdo->prepare('SELECT id, account_name, bank_name, bank_branch, bank_card_no, reserved_mobile, status, created_at, updated_at FROM user_bank_accounts WHERE user_id = ? LIMIT 1');
        $bankStmt->execute([$user['id']]);
        $legacy = $bankStmt->fetch();
        if ($legacy) {
            $legacy['bank_card_masked'] = mask_bank_card($legacy['bank_card_no']);
            $legacy['type'] = 'bank';
            $legacy['payout_type_text'] = '银行卡';
            $legacy['account_no'] = $legacy['bank_card_no'];
            $legacy['account_no_masked'] = $legacy['bank_card_masked'];
            $legacy['wechat_id'] = '';
            $legacy['qr_image_url'] = '';
            $bank = $legacy;
        }
    }

    $verifyStmt = db()->prepare('SELECT id, real_name, id_card, id_card_front, id_card_back, handheld_id_card, status, reject_reason, created_at, updated_at FROM user_verify WHERE user_id = ? LIMIT 1');
    $verifyStmt->execute([$user['id']]);
    $verify = $verifyStmt->fetch();

    $counts = [];
    $countStmt = db()->prepare('SELECT status, COUNT(*) AS c FROM orders WHERE user_id = ? GROUP BY status');
    $countStmt->execute([$user['id']]);
    while ($row = $countStmt->fetch()) {
        $counts[$row['status']] = (int) $row['c'];
    }

    unset($user['password']);
    $user['id_card_masked'] = mask_id_card($user['id_card']);

    json_success([
        'user' => $user,
        'verify' => $verify,
        'bank' => $bank,
        'payout_accounts' => $payoutAccounts,
        'payout_default' => $payoutDefault,
        'order_status_count' => $counts,
    ]);
}

function user_profile_update(): void
{
    $user = require_user();
    $data = request_data();

    if ($user['realname_status'] === 'approved') {
        json_error('实名已通过，仅允许修改手机号');
    }

    $name = trim($data['name'] ?? $user['name']);
    $idCard = strtoupper(trim($data['id_card'] ?? $user['id_card']));

    if ($name === '') {
        json_error('姓名不能为空');
    }
    if (!valid_id_card($idCard)) {
        json_error('身份证号格式不正确');
    }

    $stmt = db()->prepare('UPDATE users SET name = ?, id_card = ? WHERE id = ?');
    $stmt->execute([$name, $idCard, $user['id']]);

    json_success(null, '资料已更新');
}

function user_mobile_update(): void
{
    $user = require_user();
    $data = request_data();
    $mobile = trim((string) ($data['mobile'] ?? ''));

    if (!valid_mobile($mobile)) {
        json_error('手机号格式不正确');
    }

    $stmt = db()->prepare('SELECT id FROM users WHERE mobile = ? AND id <> ? LIMIT 1');
    $stmt->execute([$mobile, $user['id']]);
    if ($stmt->fetch()) {
        json_error('手机号已被占用');
    }

    $stmt = db()->prepare('UPDATE users SET mobile = ? WHERE id = ?');
    $stmt->execute([$mobile, $user['id']]);

    json_success(null, '手机号已更新');
}

function ensure_payout_table(): void
{
    if (table_exists('user_payout_accounts')) {
        return;
    }

    // Auto-create for already-installed systems (so user doesn't need to re-install).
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
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_payout_user (user_id),
  INDEX idx_payout_default (user_id, is_default),
  INDEX idx_payout_type (user_id, type),
  CONSTRAINT fk_payout_user_id FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL);
}

function user_payout_accounts_list(): void
{
    $user = require_user();
    ensure_payout_table();

    $stmt = db()->prepare('SELECT * FROM user_payout_accounts WHERE user_id = ? AND status = 1 ORDER BY is_default DESC, sort_order ASC, id DESC');
    $stmt->execute([$user['id']]);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row['account_no_masked'] = '';
        if (($row['type'] ?? '') === 'bank') {
            $row['account_no_masked'] = mask_bank_card($row['account_no'] ?? '');
        } elseif (!empty($row['account_no'])) {
            $value = (string) $row['account_no'];
            $row['account_no_masked'] = mb_substr($value, 0, 2) . '****' . mb_substr($value, -2);
        }
    }
    unset($row);

    json_success($rows);
}

function user_payout_account_save(): void
{
    $user = require_user();
    $data = request_data();

    // Backward-compatible: old bank page posts bank_card_no, etc.
    $type = trim((string) ($data['type'] ?? 'bank'));
    if ($type === '') {
        $type = 'bank';
    }
    if (!in_array($type, ['bank', 'alipay', 'wechat'], true)) {
        json_error('收款方式类型不支持');
    }

    // If table doesn't exist yet, create it and migrate legacy single bank (if any).
    ensure_payout_table();
    $pdo = db();

    $id = (int) ($data['id'] ?? 0);
    $isDefault = !empty($data['is_default']) ? 1 : 0;
    $sortOrder = (int) ($data['sort_order'] ?? 0);
    $status = isset($data['status']) ? (int) $data['status'] : 1;
    $status = $status === 0 ? 0 : 1;

    $accountName = trim((string) ($data['account_name'] ?? ''));
    $accountNo = trim((string) ($data['account_no'] ?? ($data['bank_card_no'] ?? '')));
    $bankName = trim((string) ($data['bank_name'] ?? ''));
    $bankBranch = trim((string) ($data['bank_branch'] ?? ''));
    $reservedMobile = trim((string) ($data['reserved_mobile'] ?? ''));
    $wechatId = trim((string) ($data['wechat_id'] ?? ''));
    $qrImageUrl = trim((string) ($data['qr_image_url'] ?? ''));

    if ($accountName === '') {
        $accountName = $user['name'] ?? '';
    }

    if ($type === 'bank') {
        $accountNo = preg_replace('/\s+/', '', $accountNo);
        if ($accountName === '' || $bankName === '' || $bankBranch === '' || $accountNo === '') {
            json_error('请完整填写银行卡信息');
        }
        if (!preg_match('/^\d{10,30}$/', $accountNo)) {
            json_error('银行卡号格式不正确');
        }
        if ($reservedMobile !== '' && !valid_mobile($reservedMobile)) {
            json_error('预留手机号格式不正确');
        }
    } elseif ($type === 'alipay') {
        if ($accountNo === '' && $qrImageUrl === '') {
            json_error('请填写支付宝账号或上传收款码');
        }
    } elseif ($type === 'wechat') {
        if ($wechatId === '' && $qrImageUrl === '') {
            json_error('请填写微信号或上传微信收款码');
        }
    }

    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT id FROM user_payout_accounts WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$id, $user['id']]);
        if (!$stmt->fetch()) {
            json_error('记录不存在');
        }

        $stmt = $pdo->prepare('UPDATE user_payout_accounts SET type = ?, account_name = ?, account_no = ?, bank_name = ?, bank_branch = ?, reserved_mobile = ?, wechat_id = ?, qr_image_url = ?, is_default = ?, sort_order = ?, status = ?, review_status = ?, review_remark = NULL, reviewed_at = NULL, reviewed_by = NULL WHERE id = ? AND user_id = ?');
        $stmt->execute([$type, $accountName ?: null, $accountNo ?: null, $bankName ?: null, $bankBranch ?: null, $reservedMobile ?: null, $wechatId ?: null, $qrImageUrl ?: null, $isDefault, $sortOrder, $status, 'pending', $id, $user['id']]);
    } else {
        // Auto default if first account.
        $countStmt = $pdo->prepare('SELECT COUNT(*) c FROM user_payout_accounts WHERE user_id = ? AND status = 1');
        $countStmt->execute([$user['id']]);
        $count = (int) (($countStmt->fetch()['c'] ?? 0));
        if ($count === 0) {
            $isDefault = 1;
        }

        $stmt = $pdo->prepare('INSERT INTO user_payout_accounts (user_id, type, account_name, account_no, bank_name, bank_branch, reserved_mobile, wechat_id, qr_image_url, is_default, sort_order, status, review_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$user['id'], $type, $accountName ?: null, $accountNo ?: null, $bankName ?: null, $bankBranch ?: null, $reservedMobile ?: null, $wechatId ?: null, $qrImageUrl ?: null, $isDefault, $sortOrder, $status, 'pending']);
        $id = (int) $pdo->lastInsertId();
    }

    if ($isDefault === 1) {
        $stmt = $pdo->prepare('UPDATE user_payout_accounts SET is_default = 0 WHERE user_id = ? AND id <> ?');
        $stmt->execute([$user['id'], $id]);
    }

    // Keep the legacy bank table in sync so older admin screens and exports still see a usable payout entry.
    $legacyBankName = $bankName;
    $legacyBankBranch = $bankBranch;
    $legacyAccountNo = $accountNo;
    if ($type === 'alipay') {
        $legacyBankName = '支付宝';
        $legacyBankBranch = '默认收款方式';
        $legacyAccountNo = $accountNo !== '' ? $accountNo : ('收款码:' . $qrImageUrl);
    } elseif ($type === 'wechat') {
        $legacyBankName = '微信';
        $legacyBankBranch = $wechatId !== '' ? ('微信号:' . $wechatId) : '默认收款方式';
        $legacyAccountNo = $wechatId !== '' ? $wechatId : ('收款码:' . $qrImageUrl);
    }

    if ($legacyAccountNo !== '') {
        $legacyStmt = $pdo->prepare('SELECT id FROM user_bank_accounts WHERE user_id = ? LIMIT 1');
        $legacyStmt->execute([$user['id']]);
        $legacy = $legacyStmt->fetch();
        if ($legacy) {
            $stmt = $pdo->prepare('UPDATE user_bank_accounts SET account_name = ?, bank_name = ?, bank_branch = ?, bank_card_no = ?, reserved_mobile = ?, status = ? WHERE user_id = ?');
            $stmt->execute([
                $accountName ?: null,
                $legacyBankName ?: null,
                $legacyBankBranch ?: null,
                $legacyAccountNo ?: null,
                $reservedMobile ?: null,
                $status,
                $user['id'],
            ]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO user_bank_accounts (user_id, account_name, bank_name, bank_branch, bank_card_no, reserved_mobile, status) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([
                $user['id'],
                $accountName ?: null,
                $legacyBankName ?: null,
                $legacyBankBranch ?: null,
                $legacyAccountNo ?: null,
                $reservedMobile ?: null,
                $status,
            ]);
        }
    }

    json_success(['id' => $id], '收款账户已保存');
}

function user_payout_account_delete(): void
{
    $user = require_user();
    ensure_payout_table();
    $data = request_data();
    $id = (int) ($data['id'] ?? 0);
    if ($id <= 0) {
        json_error('参数错误');
    }

    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, is_default FROM user_payout_accounts WHERE id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([$id, $user['id']]);
    $row = $stmt->fetch();
    if (!$row) {
        json_error('记录不存在');
    }

    $stmt = $pdo->prepare('UPDATE user_payout_accounts SET status = 0, is_default = 0 WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $user['id']]);

    if ((int) ($row['is_default'] ?? 0) === 1) {
        $next = $pdo->prepare('SELECT id FROM user_payout_accounts WHERE user_id = ? AND status = 1 ORDER BY sort_order ASC, id DESC LIMIT 1');
        $next->execute([$user['id']]);
        $nid = (int) ($next->fetchColumn() ?: 0);
        if ($nid > 0) {
            $pdo->prepare('UPDATE user_payout_accounts SET is_default = 1 WHERE id = ? AND user_id = ?')->execute([$nid, $user['id']]);
        }
    }

    json_success(null, '已删除');
}

function user_payout_account_set_default(): void
{
    $user = require_user();
    ensure_payout_table();
    $data = request_data();
    $id = (int) ($data['id'] ?? 0);
    if ($id <= 0) {
        json_error('参数错误');
    }

    $pdo = db();
    $stmt = $pdo->prepare('SELECT id FROM user_payout_accounts WHERE id = ? AND user_id = ? AND status = 1 LIMIT 1');
    $stmt->execute([$id, $user['id']]);
    if (!$stmt->fetch()) {
        json_error('记录不存在');
    }

    $pdo->prepare('UPDATE user_payout_accounts SET is_default = 0 WHERE user_id = ?')->execute([$user['id']]);
    $pdo->prepare('UPDATE user_payout_accounts SET is_default = 1 WHERE id = ? AND user_id = ?')->execute([$id, $user['id']]);

    json_success(null, '已设为默认');
}

function user_verify_submit(): void
{
    $user = require_user();
    $data = request_data();

    if ($user['realname_status'] === 'approved') {
        json_error('实名认证已通过，不可再次提交或修改');
    }

    $realName = trim($data['real_name'] ?? '');
    $idCard = strtoupper(trim($data['id_card'] ?? ''));
    $front = trim($data['id_card_front'] ?? '');
    $back = trim($data['id_card_back'] ?? '');
    $handheld = trim($data['handheld_id_card'] ?? '');

    if ($realName === '') {
        json_error('姓名不能为空');
    }
    if (!valid_id_card($idCard)) {
        json_error('身份证号格式不正确');
    }

    $pdo = db();
    $exists = $pdo->prepare('SELECT id, status FROM user_verify WHERE user_id = ? LIMIT 1');
    $exists->execute([$user['id']]);
    $old = $exists->fetch();

    if ($old && ($old['status'] ?? '') === 'approved') {
        json_error('实名认证已通过，不可再次提交或修改');
    }

    if ($old) {
        $stmt = $pdo->prepare('UPDATE user_verify SET real_name = ?, id_card = ?, id_card_front = ?, id_card_back = ?, handheld_id_card = ?, status = ?, reject_reason = NULL WHERE user_id = ?');
        $stmt->execute([$realName, $idCard, $front ?: null, $back ?: null, $handheld ?: null, 'pending', $user['id']]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO user_verify (user_id, real_name, id_card, id_card_front, id_card_back, handheld_id_card, status) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$user['id'], $realName, $idCard, $front ?: null, $back ?: null, $handheld ?: null, 'pending']);
    }

    $stmt = $pdo->prepare('UPDATE users SET name = ?, id_card = ?, realname_status = ? WHERE id = ?');
    $stmt->execute([$realName, $idCard, 'pending', $user['id']]);

    json_success(null, '实名认证资料已提交，等待审核');
}

function user_bank_save(): void
{
    $user = require_user();
    $data = request_data();

    $accountName = trim($data['account_name'] ?? '');
    $bankName = trim($data['bank_name'] ?? '');
    $bankBranch = trim($data['bank_branch'] ?? '');
    $bankCardNo = preg_replace('/\s+/', '', trim($data['bank_card_no'] ?? ''));
    $reservedMobile = trim($data['reserved_mobile'] ?? '');

    if ($accountName === '' || $bankName === '' || $bankBranch === '' || $bankCardNo === '') {
        json_error('请完整填写银行卡信息');
    }
    if (!preg_match('/^\d{10,30}$/', $bankCardNo)) {
        json_error('银行卡号格式不正确');
    }
    if ($reservedMobile !== '' && !valid_mobile($reservedMobile)) {
        json_error('预留手机号格式不正确');
    }

    $pdo = db();
    $existsStmt = $pdo->prepare('SELECT id FROM user_bank_accounts WHERE user_id = ? LIMIT 1');
    $existsStmt->execute([$user['id']]);
    $old = $existsStmt->fetch();

    if ($old) {
        $stmt = $pdo->prepare('UPDATE user_bank_accounts SET account_name = ?, bank_name = ?, bank_branch = ?, bank_card_no = ?, reserved_mobile = ?, status = 1 WHERE user_id = ?');
        $stmt->execute([$accountName, $bankName, $bankBranch, $bankCardNo, $reservedMobile ?: null, $user['id']]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO user_bank_accounts (user_id, account_name, bank_name, bank_branch, bank_card_no, reserved_mobile, status) VALUES (?, ?, ?, ?, ?, ?, 1)');
        $stmt->execute([$user['id'], $accountName, $bankName, $bankBranch, $bankCardNo, $reservedMobile ?: null]);
    }

    json_success(null, '收款账户已保存');
}

function user_quotes_list(): void
{
    $stmt = db()->query('SELECT id, name, category_name, today_price, yesterday_price, change_amount, is_show, remark, updated_at FROM quote_categories WHERE status = 1 AND is_show = 1 ORDER BY sort_order ASC, id DESC');
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $change = (float) $row['change_amount'];
        $row['change_status'] = $change > 0 ? 'up' : ($change < 0 ? 'down' : 'flat');
    }

    json_success([
        'updated_at' => $rows[0]['updated_at'] ?? date('Y-m-d H:i:s'),
        'items' => $rows,
    ]);
}

function user_order_create(): void
{
    if (get_setting('enable_order', '1') !== '1') {
        json_error('当前暂未开放报单');
    }

    $user = require_user();
    ensure_order_eligible($user);

    $data = request_data();
    $deliveryMethod = trim((string) ($data['delivery_method'] ?? 'express'));
    $expressCompany = trim($data['express_company'] ?? '');
    $expressNo = trim($data['express_no'] ?? '');
    $remark = trim($data['remark'] ?? '');
    $isStorage = $deliveryMethod === 'storage' ? 1 : (!empty($data['is_storage']) ? 1 : 0);

    if (!in_array($deliveryMethod, ['express', 'door', 'storage'], true)) {
        $deliveryMethod = 'express';
    }

    $items = $data['items'] ?? [];
    if (is_string($items)) {
        $decoded = json_decode($items, true);
        $items = is_array($decoded) ? $decoded : [];
    }
    if (!is_array($items)) {
        $items = [];
    }

    if (!$items) {
        $categoryId = (int) ($data['quote_category_id'] ?? 0);
        $quantity = (int) ($data['quantity'] ?? 0);
        if ($categoryId > 0 && $quantity > 0) {
            $items = [[
                'quote_category_id' => $categoryId,
                'quantity' => $quantity,
            ]];
        }
    }

    $imageUrls = $data['image_urls'] ?? [];
    if (is_string($imageUrls)) {
        $imageUrls = array_filter(array_map('trim', explode(',', $imageUrls)));
    }
    if (!is_array($imageUrls)) {
        $imageUrls = [];
    }

    $normalizedItems = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $categoryId = (int) ($item['quote_category_id'] ?? 0);
        $quantity = (int) ($item['quantity'] ?? 0);
        if ($categoryId <= 0 || $quantity <= 0) {
            continue;
        }
        $normalizedItems[] = [
            'quote_category_id' => $categoryId,
            'quantity' => $quantity,
        ];
    }

    if (!$normalizedItems) {
        json_error('请至少选择一项酒品并填写数量');
    }

    if ($deliveryMethod === 'express' && ($expressCompany === '' || $expressNo === '')) {
        json_error('请填写快递公司和快递单号');
    }

    if ($deliveryMethod === 'door') {
        $expressCompany = '预约上门';
        $expressNo = null;
    }

    if ($deliveryMethod === 'storage') {
        $expressCompany = '我要寄存';
        $expressNo = null;
        $isStorage = 1;
    }

    $categoryIds = array_values(array_unique(array_column($normalizedItems, 'quote_category_id')));
    $placeholders = implode(',', array_fill(0, count($categoryIds), '?'));
    $stmt = db()->prepare("SELECT id, name, today_price, status FROM quote_categories WHERE id IN ({$placeholders})");
    $stmt->execute($categoryIds);
    $categories = [];
    foreach ($stmt->fetchAll() as $row) {
        $categories[(int) $row['id']] = $row;
    }

    foreach ($normalizedItems as $item) {
        $category = $categories[$item['quote_category_id']] ?? null;
        if (!$category || (int) $category['status'] !== 1) {
            json_error('存在不可用的酒品类，请刷新后重试');
        }
    }

    $pdo = db();
    $pdo->beginTransaction();
    $orderNos = [];
    $totalEstimated = 0.0;
    $statusRemarkMap = [
        'express' => '用户提交快递报单',
        'door' => '用户提交上门预约',
        'storage' => '用户提交寄存申请',
    ];

    try {
        $insertStmt = $pdo->prepare('INSERT INTO orders (order_no, user_id, quote_category_id, product_name_snapshot, unit_price_snapshot, quantity, estimated_amount, express_company, express_no, image_urls, is_storage, remark, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $logStmt = $pdo->prepare('INSERT INTO order_logs (order_id, old_status, new_status, operator_id, operator_type, remark) VALUES (?, ?, ?, ?, ?, ?)');

        foreach ($normalizedItems as $item) {
            $category = $categories[$item['quote_category_id']];
            $unitPrice = (float) $category['today_price'];
            $estimated = round($unitPrice * $item['quantity'], 2);
            $orderNo = generate_no('BD');

            $insertStmt->execute([
                $orderNo,
                $user['id'],
                $item['quote_category_id'],
                $category['name'],
                $unitPrice,
                $item['quantity'],
                $estimated,
                $expressCompany ?: null,
                $expressNo ?: null,
                $imageUrls ? json_encode(array_values($imageUrls), JSON_UNESCAPED_UNICODE) : null,
                $isStorage,
                $remark ?: null,
                'pending_review',
            ]);

            $orderId = (int) $pdo->lastInsertId();
            $logStmt->execute([$orderId, null, 'pending_review', $user['id'], 'user', $statusRemarkMap[$deliveryMethod] ?? '用户提交报单']);

            $orderNos[] = $orderNo;
            $totalEstimated += $estimated;
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_error('报单提交失败：' . $e->getMessage());
    }

    json_success([
        'order_nos' => $orderNos,
        'estimated_amount' => round($totalEstimated, 2),
        'delivery_method' => $deliveryMethod,
        'delivery_method_text' => fetch_order_delivery_method_map()[$deliveryMethod] ?? $deliveryMethod,
    ], '报单提交成功');
}

function user_orders_list(): void
{
    $user = require_user();
    $status = trim($_GET['status'] ?? '');
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $limit = max(1, min(50, (int) ($_GET['limit'] ?? 10)));
    $offset = ($page - 1) * $limit;

    $where = ' WHERE user_id = ?';
    $params = [$user['id']];

    if ($status !== '') {
        $where .= ' AND status = ?';
        $params[] = $status;
    }

    $countStmt = db()->prepare('SELECT COUNT(*) AS c FROM orders' . $where);
    $countStmt->execute($params);
    $count = (int) $countStmt->fetch()['c'];

    $sql = 'SELECT id, order_no, product_name_snapshot, quantity, unit_price_snapshot, estimated_amount, final_amount, express_company, express_no, status, is_storage, created_at, updated_at
            FROM orders' . $where . ' ORDER BY id DESC LIMIT ' . $offset . ', ' . $limit;
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $map = fetch_order_status_map();
    foreach ($rows as &$row) {
        $row['status_text'] = $map[$row['status']] ?? $row['status'];
        $row['delivery_method'] = detect_order_delivery_method($row);
        $row['delivery_method_text'] = detect_order_delivery_method_text($row);
    }

    json_success([
        'list' => $rows,
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $count,
        ],
    ]);
}

function user_order_detail(): void
{
    $user = require_user();
    ensure_orders_inbound_columns();
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        json_error('参数错误');
    }

    $stmt = db()->prepare('SELECT * FROM orders WHERE id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([$id, $user['id']]);
    $order = $stmt->fetch();

    if (!$order) {
        json_error('报单不存在');
    }

    $order['status_text'] = fetch_order_status_map()[$order['status']] ?? $order['status'];
    $order['image_urls'] = $order['image_urls'] ? json_decode($order['image_urls'], true) : [];
    $order['inbound_image_urls'] = $order['inbound_image_urls'] ? json_decode($order['inbound_image_urls'], true) : [];
    $order['delivery_method'] = detect_order_delivery_method($order);
    $order['delivery_method_text'] = detect_order_delivery_method_text($order);

    $logsStmt = db()->prepare('SELECT old_status, new_status, operator_type, remark, created_at FROM order_logs WHERE order_id = ? ORDER BY id ASC');
    $logsStmt->execute([$id]);
    $logs = $logsStmt->fetchAll();

    $paymentStmt = db()->prepare('SELECT payment_no, should_amount, actual_amount, payment_method, payment_time, status, remark FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1');
    $paymentStmt->execute([$id]);
    $payment = $paymentStmt->fetch();

    json_success([
        'order' => $order,
        'logs' => $logs,
        'payment' => $payment,
    ]);
}

function user_payments_list(): void
{
    $user = require_user();
    $stmt = db()->prepare('SELECT p.id, p.payment_no, p.order_id, o.order_no, p.should_amount, p.actual_amount, p.payment_method, p.payment_time, p.status, p.remark, p.created_at
                           FROM payments p
                           LEFT JOIN orders o ON o.id = p.order_id
                           WHERE p.user_id = ?
                           ORDER BY p.id DESC');
    $stmt->execute([$user['id']]);
    $rows = $stmt->fetchAll();
    json_success($rows);
}

function user_default_address(): void
{
    $stmt = db()->query('SELECT id, receiver_name, receiver_mobile, province, city, district, detail_address, remark, is_default, status FROM addresses WHERE status = 1 ORDER BY is_default DESC, id DESC LIMIT 1');
    $address = $stmt->fetch();
    if (!$address) {
        json_error('暂无可用收货地址');
    }
    json_success($address);
}

function upload_image(): void
{
    $isUser = !empty($_SESSION['user_id']);
    $isAdmin = !empty($_SESSION['admin_id']);
    if (!$isUser && !$isAdmin) {
        json_error('请先登录后上传', 401);
    }

    if (empty($_FILES['file'])) {
        json_error('未接收到文件');
    }

    $file = $_FILES['file'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        json_error('上传失败，错误码：' . $file['error']);
    }

    $maxSize = (int) config('security.upload_max_size', 2 * 1024 * 1024);
    if ((int) $file['size'] > $maxSize) {
        json_error('文件不能超过2MB');
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowExt = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowExt, true)) {
        json_error('仅支持jpg/jpeg/png/webp');
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    $allowMime = ['image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($mime, $allowMime, true)) {
        json_error('文件类型非法');
    }

    $subDir = date('Ym') . '/' . date('d');
    $saveDir = rtrim(config('app.upload_dir'), '/') . '/' . $subDir;
    if (!is_dir($saveDir) && !mkdir($saveDir, 0775, true) && !is_dir($saveDir)) {
        json_error('创建目录失败');
    }

    $filename = uniqid('img_', true) . '.' . $ext;
    $fullPath = $saveDir . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
        json_error('保存文件失败');
    }

    $url = rtrim(config('app.upload_url_prefix', '/uploads'), '/') . '/' . $subDir . '/' . $filename;
    json_success(['url' => $url], '上传成功');
}

function public_wechat_registry_submit(): void
{
    ensure_wechat_registry_table();
    $data = request_data();

    $wechatId = trim((string) ($data['wechat_id'] ?? ''));
    $remark = trim((string) ($data['remark'] ?? ''));
    $mobileText = trim((string) ($data['mobiles'] ?? ''));

    if ($wechatId === '' || $mobileText === '') {
        json_error('请填写微信号和手机号');
    }

    $mobiles = normalize_wechat_registry_mobiles($mobileText);
    save_wechat_registry_entries($wechatId, $remark, $mobiles, null);

    json_success([
        'count' => count($mobiles),
        'wechat_id' => $wechatId,
    ], '登记成功');
}
