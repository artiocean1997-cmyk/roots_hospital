CREATE TABLE IF NOT EXISTS `calendar_notes` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `note_date` date NOT NULL,
    `title` varchar(255) NOT NULL,
    `notes` text DEFAULT NULL,
    `created_by` int(11) DEFAULT NULL,
    `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`id`),
    KEY `note_date` (`note_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
