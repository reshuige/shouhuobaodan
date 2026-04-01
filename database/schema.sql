CREATE DATABASE IF NOT EXISTS baodan DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE baodan;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS operation_logs;
DROP TABLE IF EXISTS login_logs;
DROP TABLE IF EXISTS system_settings;
DROP TABLE IF EXISTS wechat_mobile_registry;
DROP TABLE IF EXISTS inventory_transactions;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS addresses;
DROP TABLE IF EXISTS order_logs;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS quote_price_logs;
DROP TABLE IF EXISTS quote_categories;
DROP TABLE IF EXISTS user_payout_accounts;
DROP TABLE IF EXISTS user_bank_accounts;
DROP TABLE IF EXISTS user_verify;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS admins;

CREATE TABLE admins (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  username VARCHAR(50) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('super', 'operator') NOT NULL DEFAULT 'operator',
  status TINYINT NOT NULL DEFAULT 1 COMMENT '1=正常,0=禁用',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE users (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  mobile VARCHAR(20) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  name VARCHAR(50) NOT NULL,
  id_card VARCHAR(30) NOT NULL,
  avatar VARCHAR(255) NULL,
  realname_status ENUM('unsubmitted', 'pending', 'approved', 'rejected') NOT NULL DEFAULT 'unsubmitted',
  status TINYINT NOT NULL DEFAULT 1 COMMENT '1=正常,0=禁用',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_users_name (name),
  INDEX idx_users_status (status),
  INDEX idx_users_realname_status (realname_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE user_verify (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  real_name VARCHAR(50) NOT NULL,
  id_card VARCHAR(30) NOT NULL,
  id_card_front VARCHAR(255) NULL,
  id_card_back VARCHAR(255) NULL,
  handheld_id_card VARCHAR(255) NULL,
  status ENUM('unsubmitted', 'pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  reject_reason VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_user_verify_user_id (user_id),
  CONSTRAINT fk_user_verify_user_id FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE user_bank_accounts (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  account_name VARCHAR(50) NOT NULL,
  bank_name VARCHAR(100) NOT NULL,
  bank_branch VARCHAR(120) NOT NULL,
  bank_card_no VARCHAR(40) NOT NULL,
  reserved_mobile VARCHAR(20) NULL,
  status TINYINT NOT NULL DEFAULT 1 COMMENT '1=可用,0=停用',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_user_bank_user_id (user_id),
  CONSTRAINT fk_user_bank_user_id FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE user_payout_accounts (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  type ENUM('bank', 'alipay', 'wechat') NOT NULL DEFAULT 'bank',
  account_name VARCHAR(50) NULL COMMENT '收款人/开户名',
  account_no VARCHAR(80) NULL COMMENT '银行卡号/支付宝账号/微信收款ID',
  bank_name VARCHAR(100) NULL,
  bank_branch VARCHAR(120) NULL,
  reserved_mobile VARCHAR(20) NULL,
  wechat_id VARCHAR(60) NULL COMMENT '微信号（可选）',
  qr_image_url VARCHAR(255) NULL COMMENT '收款码图片（可选）',
  is_default TINYINT NOT NULL DEFAULT 0 COMMENT '1=默认收款方式',
  sort_order INT NOT NULL DEFAULT 0,
  status TINYINT NOT NULL DEFAULT 1 COMMENT '1=可用,0=停用',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_payout_user (user_id),
  INDEX idx_payout_default (user_id, is_default),
  INDEX idx_payout_type (user_id, type),
  CONSTRAINT fk_payout_user_id FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE quote_categories (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL,
  category_name VARCHAR(80) NOT NULL,
  today_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  yesterday_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  change_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  is_show TINYINT NOT NULL DEFAULT 1 COMMENT '1展示,0隐藏',
  sort_order INT NOT NULL DEFAULT 0,
  remark VARCHAR(255) NULL,
  status TINYINT NOT NULL DEFAULT 1 COMMENT '1启用,0停用',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_quote_sort (sort_order),
  INDEX idx_quote_show (is_show),
  INDEX idx_quote_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE quote_price_logs (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  category_id BIGINT UNSIGNED NOT NULL,
  price DECIMAL(12,2) NOT NULL,
  price_date DATE NOT NULL,
  remark VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_quote_price_logs_date (price_date),
  CONSTRAINT fk_quote_price_log_category_id FOREIGN KEY (category_id) REFERENCES quote_categories (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE orders (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  order_no VARCHAR(32) NOT NULL UNIQUE,
  user_id BIGINT UNSIGNED NOT NULL,
  quote_category_id BIGINT UNSIGNED NOT NULL,
  product_name_snapshot VARCHAR(100) NOT NULL,
  unit_price_snapshot DECIMAL(12,2) NOT NULL,
  quantity INT NOT NULL,
  estimated_amount DECIMAL(12,2) NOT NULL,
  final_amount DECIMAL(12,2) NULL,
  express_company VARCHAR(80) NULL,
  express_no VARCHAR(80) NULL,
  image_urls TEXT NULL,
  is_storage TINYINT NOT NULL DEFAULT 0,
  remark VARCHAR(255) NULL,
  inbound_remark VARCHAR(255) NULL,
  inbound_image_urls TEXT NULL,
  inbound_checked_at DATETIME NULL,
  inventory_status VARCHAR(255) NULL,
  status ENUM(
    'pending_review',
    'pending_shipment',
    'shipped',
    'signed',
    'stored',
    'qc_done',
    'completed',
    'paid',
    'returned',
    'cancelled'
  ) NOT NULL DEFAULT 'pending_review',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_orders_user_id (user_id),
  INDEX idx_orders_status (status),
  INDEX idx_orders_created_at (created_at),
  CONSTRAINT fk_orders_user_id FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_orders_quote_category_id FOREIGN KEY (quote_category_id) REFERENCES quote_categories (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE order_logs (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  old_status VARCHAR(40) NULL,
  new_status VARCHAR(40) NOT NULL,
  operator_id BIGINT UNSIGNED NULL,
  operator_type ENUM('user', 'admin', 'system') NOT NULL DEFAULT 'system',
  remark VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_order_logs_order_id (order_id),
  CONSTRAINT fk_order_logs_order_id FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE addresses (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  receiver_name VARCHAR(50) NOT NULL,
  receiver_mobile VARCHAR(20) NOT NULL,
  province VARCHAR(40) NOT NULL,
  city VARCHAR(40) NOT NULL,
  district VARCHAR(40) NOT NULL,
  detail_address VARCHAR(255) NOT NULL,
  remark VARCHAR(255) NULL,
  is_default TINYINT NOT NULL DEFAULT 0,
  status TINYINT NOT NULL DEFAULT 1 COMMENT '1启用,0停用',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_addresses_default (is_default),
  INDEX idx_addresses_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE payments (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  payment_no VARCHAR(32) NOT NULL UNIQUE,
  order_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  should_amount DECIMAL(12,2) NOT NULL,
  actual_amount DECIMAL(12,2) NOT NULL,
  payment_method VARCHAR(40) NOT NULL DEFAULT 'bank_transfer',
  payment_time DATETIME NULL,
  status ENUM('pending', 'paid', 'failed') NOT NULL DEFAULT 'pending',
  remark VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_payments_user_id (user_id),
  INDEX idx_payments_order_id (order_id),
  INDEX idx_payments_status (status),
  CONSTRAINT fk_payments_order_id FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_payments_user_id FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE inventory_transactions (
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

CREATE TABLE wechat_mobile_registry (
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

CREATE TABLE system_settings (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  `key` VARCHAR(80) NOT NULL UNIQUE,
  `value` TEXT NULL,
  remark VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE login_logs (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_type ENUM('user', 'admin') NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  ip VARCHAR(64) NOT NULL,
  user_agent VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_login_logs_user (user_type, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE operation_logs (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  operator_type ENUM('admin', 'system') NOT NULL DEFAULT 'admin',
  operator_id BIGINT UNSIGNED NULL,
  module VARCHAR(50) NOT NULL,
  action VARCHAR(50) NOT NULL,
  target_id BIGINT UNSIGNED NULL,
  detail TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_operation_logs_operator (operator_type, operator_id),
  INDEX idx_operation_logs_module (module)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO admins (username, password, role, status)
VALUES
('admin', '$2y$12$wNbneo1NGD3.Jg8lJ7dYQOTHr49KZDABc.psIwQyvRnjru6Uj3gia', 'super', 1);
-- 默认密码: Admin@123

INSERT INTO quote_categories (name, category_name, today_price, yesterday_price, change_amount, is_show, sort_order, remark, status)
VALUES
('i茅台散飞', '茅台', 1545.00, 1545.00, 0.00, 1, 10, NULL, 1),
('i茅台原件', '茅台', 1580.00, 1580.00, 0.00, 1, 20, NULL, 1);

INSERT INTO addresses (receiver_name, receiver_mobile, province, city, district, detail_address, remark, is_default, status)
VALUES
('孙阳', '17602940929', '中国陕西省', '西安市', '未央区', '张家堡街道常青二路益友便民集市（从十元快剪进去右转）（千池酒业仓库 报孙阳 接收）', '可以在地址后备注自己的网名，让我知道你是谁', 1, 1);

INSERT INTO system_settings (`key`, `value`, remark)
VALUES
('home_notice', '欢迎使用茅台酒回收报单系统', '首页公告'),
('order_notice', '请确保酒品信息真实，快递单号准确。', '报单说明'),
('receive_notice', '发货前请拍照留档。', '收货注意事项'),
('service_contact', '客服微信：mt9988', '客服联系方式'),
('enable_order', '1', '是否开启报单'),
('enable_register', '1', '是否开启注册'),
('quote_update_tip', '每日10:00更新报价', '每日报价更新时间说明');

SET FOREIGN_KEY_CHECKS = 1;
