<?php
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/controllers/UserController.php';
require_once dirname(__DIR__, 2) . '/app/controllers/AdminController.php';

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '';
$route = '';

if (str_starts_with($path, '/api/')) {
    $route = substr($path, 5);
} elseif ($path === '/api') {
    $route = '';
}

$route = trim((string) $route, '/');

// 支持无重写环境：/api/index.php/xxx 或 /api/index.php?r=xxx
if (str_starts_with($route, 'index.php/')) {
    $route = substr($route, strlen('index.php/'));
} elseif ($route === 'index.php') {
    $route = trim((string) ($_GET['r'] ?? ''), '/');
}

$route = trim($route, '/');
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$key = $method . ' ' . $route;

$routes = [
    // 用户端鉴权
    'POST auth/register' => 'user_auth_register',
    'POST auth/login' => 'user_auth_login',
    'POST auth/logout' => 'user_auth_logout',

    // 用户端资料
    'GET user/me' => 'user_me',
    'POST user/profile' => 'user_profile_update',
    'POST user/mobile' => 'user_mobile_update',
    'POST user/verify' => 'user_verify_submit',
    // 兼容旧路由：收款账户（已升级为“收款方式”）
    'POST user/bank' => 'user_payout_account_save',
    'GET user/payout-accounts' => 'user_payout_accounts_list',
    'POST user/payout-accounts/save' => 'user_payout_account_save',
    'POST user/payout-accounts/delete' => 'user_payout_account_delete',
    'POST user/payout-accounts/set-default' => 'user_payout_account_set_default',

    // 用户端业务
    'GET quotes/list' => 'user_quotes_list',
    'GET addresses/default' => 'user_default_address',
    'POST orders/create' => 'user_order_create',
    'GET orders/list' => 'user_orders_list',
    'GET orders/detail' => 'user_order_detail',
    'GET payments/list' => 'user_payments_list',
    'POST upload/image' => 'upload_image',
    'POST registry/wechat-mobile/submit' => 'public_wechat_registry_submit',

    // 后台鉴权
    'POST admin/auth/login' => 'admin_auth_login',
    'POST admin/auth/logout' => 'admin_auth_logout',
    'GET admin/me' => 'admin_me',

    // 后台统计
    'GET admin/dashboard' => 'admin_dashboard',

    // 后台用户管理
    'GET admin/users/list' => 'admin_users_list',
    'GET admin/users/detail' => 'admin_user_detail',
    'POST admin/users/payout-review' => 'admin_user_payout_review',
    'POST admin/users/toggle' => 'admin_user_toggle',

    // 后台实名认证
    'GET admin/verifications/list' => 'admin_verify_list',
    'POST admin/verifications/review' => 'admin_verify_review',

    // 后台银行卡
    'GET admin/banks/list' => 'admin_banks_list',

    // 后台行情
    'GET admin/quotes/list' => 'admin_quotes_list',
    'POST admin/quotes/save' => 'admin_quote_save',
    'POST admin/quotes/delete' => 'admin_quote_delete',
    'GET admin/quotes/history' => 'admin_quote_history',

    // 后台报单
    'GET admin/orders/list' => 'admin_orders_list',
    'GET admin/orders/detail' => 'admin_order_detail',
    'POST admin/orders/update' => 'admin_order_update',

    // 后台库存
    'GET admin/inventory/summary' => 'admin_inventory_summary',
    'GET admin/inventory/logs' => 'admin_inventory_logs',
    'POST admin/inventory/save' => 'admin_inventory_save',

    // 后台微信号/手机号登记
    'GET admin/wechat-registry/list' => 'admin_wechat_registry_list',
    'GET admin/wechat-registry/export' => 'admin_wechat_registry_export',
    'POST admin/wechat-registry/save' => 'admin_wechat_registry_save',
    'POST admin/wechat-registry/delete' => 'admin_wechat_registry_delete',

    // 后台地址
    'GET admin/addresses/list' => 'admin_addresses_list',
    'POST admin/addresses/save' => 'admin_address_save',
    'POST admin/addresses/delete' => 'admin_address_delete',
    'POST admin/addresses/set-default' => 'admin_address_set_default',

    // 后台打款
    'GET admin/payments/list' => 'admin_payments_list',
    'POST admin/payments/save' => 'admin_payment_save',
    'POST admin/payments/sync-waiting' => 'admin_payments_sync_waiting',

    // 后台系统配置
    'GET admin/settings/list' => 'admin_settings_list',
    'POST admin/settings/save' => 'admin_settings_save',
];

try {
    if (!isset($routes[$key])) {
        json_error('接口不存在：' . $key, 404, 404);
    }

    $handler = $routes[$key];
    if (!function_exists($handler)) {
        json_error('接口处理器缺失：' . $handler, 500, 500);
    }

    $handler();
} catch (Throwable $e) {
    if (config('app.debug', false)) {
        json_error($e->getMessage(), 500, 500);
    }
    json_error('系统异常', 500, 500);
}
