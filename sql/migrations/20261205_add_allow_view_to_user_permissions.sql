ALTER TABLE `user_permissions`
    ADD COLUMN `allow_view` varchar(50) DEFAULT 'Access' AFTER `allow_entry`;
