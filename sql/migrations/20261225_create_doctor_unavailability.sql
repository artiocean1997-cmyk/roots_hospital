CREATE TABLE IF NOT EXISTS `doctor_unavailability` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `doctor_id` int(11) NOT NULL,
    `from_datetime` datetime NOT NULL,
    `to_datetime` datetime NOT NULL,
    `reason` varchar(100) NOT NULL,
    `description` text DEFAULT NULL,
    `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
    `created_by` int(11) DEFAULT NULL,
    `updated_by` int(11) DEFAULT NULL,
    `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
    `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
    PRIMARY KEY (`id`),
    KEY `doctor_id` (`doctor_id`),
    KEY `from_to` (`from_datetime`, `to_datetime`),
    KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
