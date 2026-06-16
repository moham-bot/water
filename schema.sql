-- Create database with Arabic collation support
CREATE DATABASE IF NOT EXISTS `water_ghail_management`
CHARACTER SET utf8mb4
COLLATE utf8mb4_general_ci;

USE `water_ghail_management`;

-- 1. Tariffs Table
CREATE TABLE IF NOT EXISTS `tariffs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `rate_per_cubic_meter` DECIMAL(10, 2) NOT NULL,
  `fixed_fee` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 2. Subscribers Table
CREATE TABLE IF NOT EXISTS `subscribers` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `account_number` VARCHAR(50) UNIQUE NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(20) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `region` VARCHAR(100) NOT NULL DEFAULT '',
  `tariff_id` INT NOT NULL,
  `meter_number` VARCHAR(50) NOT NULL DEFAULT '',
  `initial_reading` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  `current_reading` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `meter_status` VARCHAR(50) NOT NULL DEFAULT 'ممتاز',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`tariff_id`) REFERENCES `tariffs` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Add indexes for performance optimization
CREATE INDEX idx_subscribers_status ON subscribers(status);
CREATE INDEX idx_subscribers_account ON subscribers(account_number);

-- 3. Invoices Table
CREATE TABLE IF NOT EXISTS `invoices` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `invoice_number` VARCHAR(50) UNIQUE NOT NULL,
  `subscriber_id` INT NOT NULL,
  `billing_date` DATE NOT NULL,
  `due_date` DATE NOT NULL,
  `previous_reading` DECIMAL(10, 2) NOT NULL,
  `current_reading` DECIMAL(10, 2) NOT NULL,
  `consumption` DECIMAL(10, 2) NOT NULL,
  `tariff_id` INT NOT NULL,
  `rate_per_cubic_meter` DECIMAL(10, 2) NOT NULL,
  `fixed_fee` DECIMAL(10, 2) NOT NULL,
  `meter_number` VARCHAR(50) NOT NULL DEFAULT '',
  `region` VARCHAR(100) NOT NULL DEFAULT '',
  `meter_status` VARCHAR(50) NOT NULL DEFAULT 'ممتاز',
  `billing_month` VARCHAR(50) NOT NULL DEFAULT '',
  `estimated_units` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  `work_units` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  `work_units_cost` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  `service_fees` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  `fines` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  `exemptions` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  `month_total` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  `amount_due` DECIMAL(10, 2) NOT NULL,
  `previous_balance` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  `total_due` DECIMAL(10, 2) NOT NULL,
  `amount_paid` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  `status` ENUM('unpaid', 'partially_paid', 'paid') NOT NULL DEFAULT 'unpaid',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`subscriber_id`) REFERENCES `subscribers` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`tariff_id`) REFERENCES `tariffs` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Add indexes for invoicing searches
CREATE INDEX idx_invoices_subscriber ON invoices(subscriber_id);
CREATE INDEX idx_invoices_status ON invoices(status);
CREATE INDEX idx_invoices_billing_date ON invoices(billing_date);

-- 4. Payments Table
CREATE TABLE IF NOT EXISTS `payments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `payment_number` VARCHAR(50) UNIQUE NOT NULL,
  `subscriber_id` INT NOT NULL,
  `invoice_id` INT DEFAULT NULL,
  `amount` DECIMAL(10, 2) NOT NULL,
  `payment_date` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `payment_method` VARCHAR(50) NOT NULL DEFAULT 'Cash',
  `notes` TEXT DEFAULT NULL,
  FOREIGN KEY (`subscriber_id`) REFERENCES `subscribers` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Add indexes for payments
CREATE INDEX idx_payments_subscriber ON payments(subscriber_id);
CREATE INDEX idx_payments_invoice ON payments(invoice_id);

-- Insert Default Seed Data (Tariffs)
INSERT INTO `tariffs` (`name`, `rate_per_cubic_meter`, `fixed_fee`) VALUES
('منزلي مدعوم (فئة أولى)', 150.00, 500.00),
('منزلي (فئة ثانية)', 250.00, 700.00),
('تجاري / صناعي', 400.00, 1500.00),
('حكومي / خيري', 100.00, 300.00);

-- Insert Sample Subscribers
INSERT INTO `subscribers` (`account_number`, `name`, `phone`, `address`, `region`, `tariff_id`, `meter_number`, `initial_reading`, `current_reading`, `status`, `meter_status`) VALUES
('ACC-0001', 'أحمد محمد العولقي', '770123456', 'المكلا - شارع الستين', 'المقاتل', 1, 'M-1001', 0.00, 45.00, 'active', 'ممتاز'),
('ACC-0002', 'سالم عبيد بن دحمان', '777654321', 'غيل باوزير - حي الصداع', 'المقاتل', 1, 'M-1002', 10.00, 85.00, 'active', 'ممتاز'),
('ACC-0003', 'شركة حضرموت التجارية', '733987654', 'المكلا - الديس', 'الشرج', 3, 'M-1003', 150.00, 320.00, 'active', 'ممتاز'),
('ACC-0004', 'مسجد الروضة الخيرية', '711222333', 'غيل باوزير - السوق', 'السوق', 4, 'M-1004', 0.00, 110.00, 'active', 'ممتاز'),
('ACC-0005', 'خالد صالح العكبري', '775888999', 'الشحر - الخور', 'الخور', 2, 'M-1005', 5.00, 5.00, 'active', 'ممتاز');

-- Insert Sample Invoices for test history
INSERT INTO `invoices` (`invoice_number`, `subscriber_id`, `billing_date`, `due_date`, `previous_reading`, `current_reading`, `consumption`, `tariff_id`, `rate_per_cubic_meter`, `fixed_fee`, `meter_number`, `region`, `meter_status`, `billing_month`, `estimated_units`, `work_units`, `work_units_cost`, `service_fees`, `fines`, `exemptions`, `month_total`, `amount_due`, `previous_balance`, `total_due`, `amount_paid`, `status`) VALUES
('INV-2026-0001', 1, '2026-05-15', '2026-05-30', 0.00, 30.00, 30.00, 1, 150.00, 500.00, 'M-1001', 'المقاتل', 'ممتاز', 'مايو', 0.00, 0.00, 0.00, 500.00, 0.00, 0.00, 5000.00, 5000.00, 0.00, 5000.00, 5000.00, 'paid'),
('INV-2026-0002', 1, '2026-06-15', '2026-06-30', 30.00, 45.00, 15.00, 1, 150.00, 500.00, 'M-1001', 'المقاتل', 'ممتاز', 'يونيو', 0.00, 0.00, 0.00, 500.00, 0.00, 0.00, 2750.00, 2750.00, 0.00, 2750.00, 0.00, 'unpaid'),
('INV-2026-0003', 2, '2026-06-15', '2026-06-30', 10.00, 85.00, 75.00, 1, 150.00, 500.00, 'M-1002', 'المقاتل', 'ممتاز', 'يونيو', 0.00, 0.00, 0.00, 500.00, 0.00, 0.00, 11750.00, 11750.00, 0.00, 11750.00, 5000.00, 'partially_paid');

-- Insert Sample Payments
INSERT INTO `payments` (`payment_number`, `subscriber_id`, `invoice_id`, `amount`, `payment_date`, `payment_method`, `notes`) VALUES
('PAY-2026-0001', 1, 1, 5000.00, '2026-05-20 10:30:00', 'Cash', 'تسديد فاتورة مايو كاملة'),
('PAY-2026-0002', 2, 3, 5000.00, '2026-06-16 09:15:00', 'Cash', 'دفعة من الحساب');
