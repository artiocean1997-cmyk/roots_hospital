CREATE TABLE IF NOT EXISTS `rate_card_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rate_card_id` int(11) NOT NULL,
  `doctor_id` int(11) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` varchar(50) DEFAULT 'Cash',
  `payment_account` varchar(150) DEFAULT NULL,
  `payment_additional_info` varchar(255) DEFAULT NULL,
  `payment_date` date NOT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `rate_card_id` (`rate_card_id`),
  KEY `payment_date` (`payment_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
