<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\inventory_accounting\account\sync_payment_modes.php
require_once __DIR__ . '/../../../../config/db.php';

function syncPaymentModesToAccounts($conn) {
    // 1. Ensure Payment Mode Account Groups exist
    $groups = [
        ['Assets', 'Bank Accounts'],
        ['Assets', 'Cash Accounts'],
        ['Assets', 'Cr Card Swiping Machine A/cs'],
        ['Assets', 'Online Wallets'],
        ['Liabilities', 'Credit Cards'],
        ['Assets', 'Other Payment Modes'],
        ['Assets', 'Receivable from Corp / Insurance'],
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

    foreach ($groups as $grp) {
        $type = mysqli_real_escape_string($conn, $grp[0]);
        $name = mysqli_real_escape_string($conn, $grp[1]);
        $chk = mysqli_query($conn, "SELECT id FROM account_groups WHERE group_name = '$name'");
        if (mysqli_num_rows($chk) == 0) {
            mysqli_query($conn, "INSERT INTO account_groups (account_type, group_name) VALUES ('$type', '$name')");
        }
    }

    // Helper to get group_id by group_name
    $groupMap = [];
    $gRes = mysqli_query($conn, "SELECT id, group_name, account_type FROM account_groups");
    while ($g = mysqli_fetch_assoc($gRes)) {
        $groupMap[$g['group_name']] = $g;
    }

    // 2. Sync Bank Accounts
    // Table: bank_accounts (bank_name, account_name, account_no, is_active, notes)
    $bRes = mysqli_query($conn, "SELECT * FROM bank_accounts");
    if ($bRes) {
        $grpInfo = $groupMap['Bank Accounts'] ?? ['id' => 1, 'account_type' => 'Assets'];
        while ($b = mysqli_fetch_assoc($bRes)) {
            $displayName = !empty($b['account_name']) ? $b['bank_name'] . ' (' . $b['account_name'] . ')' : $b['bank_name'];
            $cleanName = mysqli_real_escape_string($conn, $displayName);
            $notes = mysqli_real_escape_string($conn, $b['notes'] ?? '');
            $searchWords = mysqli_real_escape_string($conn, $b['account_no'] ?? '');
            $isActive = intval($b['is_active']);
            $groupId = intval($grpInfo['id']);
            $accType = mysqli_real_escape_string($conn, $grpInfo['account_type']);

            // Check if exists
            $chkAcc = mysqli_query($conn, "SELECT id FROM accounts WHERE account_group = 'Bank Accounts' AND (account_name = '$cleanName' OR account_name = '" . mysqli_real_escape_string($conn, $b['bank_name']) . "')");
            if (mysqli_num_rows($chkAcc) == 0) {
                mysqli_query($conn, "INSERT INTO accounts (account_name, group_id, account_group, account_type, search_words, notes, is_default, is_active) 
                    VALUES ('$cleanName', $groupId, 'Bank Accounts', '$accType', '$searchWords', '$notes', 0, $isActive)");
            }
        }
    }

    // 3. Sync Cash Accounts
    // Table: cash_accounts (account_name, search_words, notes, is_default, is_active)
    $cRes = mysqli_query($conn, "SELECT * FROM cash_accounts");
    if ($cRes) {
        $grpInfo = $groupMap['Cash Accounts'] ?? ['id' => 2, 'account_type' => 'Assets'];
        while ($c = mysqli_fetch_assoc($cRes)) {
            $cleanName = mysqli_real_escape_string($conn, $c['account_name']);
            $notes = mysqli_real_escape_string($conn, $c['notes'] ?? '');
            $searchWords = mysqli_real_escape_string($conn, $c['search_words'] ?? '');
            $isDefault = intval($c['is_default']);
            $isActive = intval($c['is_active']);
            $groupId = intval($grpInfo['id']);
            $accType = mysqli_real_escape_string($conn, $c['account_type'] ?: $grpInfo['account_type']);

            $chkAcc = mysqli_query($conn, "SELECT id FROM accounts WHERE account_group = 'Cash Accounts' AND account_name = '$cleanName'");
            if (mysqli_num_rows($chkAcc) == 0) {
                mysqli_query($conn, "INSERT INTO accounts (account_name, group_id, account_group, account_type, search_words, notes, is_default, is_active) 
                    VALUES ('$cleanName', $groupId, 'Cash Accounts', '$accType', '$searchWords', '$notes', $isDefault, $isActive)");
            }
        }
    }

    // 4. Sync Wallets
    // Table: wallets (account_name, search_words, notes, is_default, is_active)
    $wRes = mysqli_query($conn, "SELECT * FROM wallets");
    if ($wRes) {
        $grpInfo = $groupMap['Online Wallets'] ?? ['id' => 4, 'account_type' => 'Assets'];
        while ($w = mysqli_fetch_assoc($wRes)) {
            $cleanName = mysqli_real_escape_string($conn, $w['account_name']);
            $notes = mysqli_real_escape_string($conn, $w['notes'] ?? '');
            $searchWords = mysqli_real_escape_string($conn, $w['search_words'] ?? '');
            $isDefault = intval($w['is_default']);
            $isActive = intval($w['is_active']);
            $groupId = intval($grpInfo['id']);
            $accType = mysqli_real_escape_string($conn, $w['account_type'] ?: $grpInfo['account_type']);

            $chkAcc = mysqli_query($conn, "SELECT id FROM accounts WHERE account_group = 'Online Wallets' AND account_name = '$cleanName'");
            if (mysqli_num_rows($chkAcc) == 0) {
                mysqli_query($conn, "INSERT INTO accounts (account_name, group_id, account_group, account_type, search_words, notes, is_default, is_active) 
                    VALUES ('$cleanName', $groupId, 'Online Wallets', '$accType', '$searchWords', '$notes', $isDefault, $isActive)");
            }
        }
    }
}

// Run sync if accessed directly
syncPaymentModesToAccounts($conn);
echo "Payment modes synced to accounts successfully!";
