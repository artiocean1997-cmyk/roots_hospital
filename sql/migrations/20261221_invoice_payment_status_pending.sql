ALTER TABLE `invoices` MODIFY `payment_status` ENUM('Unpaid','Pending','Partially Paid','Paid') DEFAULT 'Pending';
UPDATE `invoices` SET `payment_status` = 'Pending' WHERE `payment_status` = 'Unpaid';
ALTER TABLE `invoices` MODIFY `payment_status` ENUM('Pending','Partially Paid','Paid') DEFAULT 'Pending';
