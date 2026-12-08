<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\inventory_accounting\account\init_table.php
require_once __DIR__ . '/../../../../config/db.php';

// 1. Create account_groups table
$createGroupTable = "CREATE TABLE IF NOT EXISTS `account_groups` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `account_type` VARCHAR(100) NOT NULL,
    `group_name` VARCHAR(150) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
mysqli_query($conn, $createGroupTable);

// 2. Create accounts table
$createAccountsTable = "CREATE TABLE IF NOT EXISTS `accounts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `account_name` VARCHAR(255) NOT NULL,
    `group_id` INT NULL,
    `account_type` VARCHAR(100) NOT NULL,
    `account_group` VARCHAR(150) NOT NULL,
    `search_words` VARCHAR(255) NULL,
    `notes` TEXT NULL,
    `is_default` TINYINT(1) DEFAULT 0,
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX (`account_type`),
    INDEX (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
mysqli_query($conn, $createAccountsTable);

// Seed Account Groups if empty
$chkGroups = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM account_groups");
$cntRow = mysqli_fetch_assoc($chkGroups);
if ($cntRow['cnt'] == 0) {
    $defaultGroups = [
        ['Assets', 'Bank Accounts'],
        ['Assets', 'Cash Accounts'],
        ['Assets', 'Cr Card Swiping Machine A/cs'],
        ['Assets', 'Online Wallets'],
        ['Assets', 'Receivable from Corp / Insurance'],
        ['Liabilities', 'Credit Cards'],
        ['Owner\'s Equity', 'Capital A/c'],
        ['Income', 'Income'],
        ['Income', 'Income from Profession'],
        ['Income', 'Other Incomes'],
        ['Expenses', 'Purchases'],
        ['Expenses', 'Direct Expenses'],
        ['Expenses', 'Administrative Expenses'],
        ['Expenses', 'Operating Expenses'],
        ['Expenses', 'Salary Expenses'],
        ['Expenses', 'Rent Expenses']
    ];
    foreach ($defaultGroups as $grp) {
        $at = mysqli_real_escape_string($conn, $grp[0]);
        $gn = mysqli_real_escape_string($conn, $grp[1]);
        mysqli_query($conn, "INSERT INTO account_groups (account_type, group_name) VALUES ('$at', '$gn')");
    }
}

// Seed Accounts from screenshot if table is empty
$chkAcc = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM accounts");
$accRow = mysqli_fetch_assoc($chkAcc);
if ($accRow['cnt'] == 0) {
    $seedAccounts = [
        ['(My Bank Name)', 'Assets', 'Bank Accounts', '', '', 1, 1],
        ['Cash In Hand', 'Assets', 'Cash Accounts', 'Cash In Hand', '', 1, 1],
        ['HDFC Bank', 'Assets', 'Bank Accounts', '', '', 0, 1],
        ['Hdfc machine 1', 'Assets', 'Cr Card Swiping Machine A/cs', '', '', 0, 1],
        ['Ocean wallet', 'Assets', 'Online Wallets', 'Ocean wallet', '', 1, 1],
        ['Wallets', 'Assets', 'Online Wallets', 'Wallets', '', 0, 1],
        ['Ocean rate card', 'Assets', 'Receivable from Corp / Insurance', '', '', 0, 1],
        ['Orient Insurance PJSC', 'Assets', 'Receivable from Corp / Insurance', '', 'Orient Insurance PJSC', 0, 1],
        ['(My Credit Card)', 'Liabilities', 'Credit Cards', 'My credit card', '', 1, 1],
        ['Owner\'s Account', 'Owner\'s Equity', 'Capital A/c', '', '', 0, 1],
        ['Debit Note Given', 'Income', 'Other Incomes', '', '', 0, 1],
        ['Income from Profession', 'Income', 'Income', '', '', 0, 1],
        ['Other Incomes', 'Income', 'Income', '', '', 0, 1],
        ['Commission Received', 'Income', 'Income', '', '', 0, 1],
        ['Other Income', 'Income', 'Income', '', '', 0, 1],
        ['Income', 'Income', 'Income', '', '', 0, 1],
        ['Consultancy Fees Income', 'Income', 'Income from Profession', '', '', 0, 1],
        ['Professional Fees', 'Income', 'Income from Profession', '', '', 0, 1],
        ['Purchases', 'Expenses', 'Purchases', '', '', 0, 1]
    ];

    foreach ($seedAccounts as $acc) {
        $name = mysqli_real_escape_string($conn, $acc[0]);
        $type = mysqli_real_escape_string($conn, $acc[1]);
        $group = mysqli_real_escape_string($conn, $acc[2]);
        $sw = mysqli_real_escape_string($conn, $acc[3]);
        $notes = mysqli_real_escape_string($conn, $acc[4]);
        $is_def = intval($acc[5]);
        $is_act = intval($acc[6]);

        mysqli_query($conn, "INSERT INTO accounts (account_name, account_type, account_group, search_words, notes, is_default, is_active) 
            VALUES ('$name', '$type', '$group', '$sw', '$notes', $is_def, $is_act)");
    }
}

echo "Accounts initialized successfully!";
