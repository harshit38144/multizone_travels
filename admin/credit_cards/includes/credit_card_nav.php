<?php
/**
 * Credit Card module navigation cards for the dashboard.
 * Reuses existing page URLs and permission helpers.
 */

require_once __DIR__ . '/credit_card_rewards_db.php';
require_once __DIR__ . '/credit_card_reports_db.php';
require_once __DIR__ . '/credit_card_notifications_db.php';
require_once __DIR__ . '/credit_card_payment_history_db.php';

function ccCanOpenCreditCardModule(): bool
{
    return isset($_SESSION['role']) && (string) $_SESSION['role'] === '1';
}

function ccCreditCardModuleAllowed(string $key): bool
{
    if (!ccCanOpenCreditCardModule()) {
        return false;
    }

    switch ($key) {
        case 'rewards':
            return ccCanManageCreditCardRewards();
        case 'reports':
            return ccCanViewCreditCardReports();
        case 'payment_history':
            return ccCanManagePaymentRecords();
        case 'notifications':
        case 'settings':
            return ccCanManageCreditCardNotifications();
        default:
            return true;
    }
}

function ccCreditCardNavItems(): array
{
    $items = [
        ['key' => 'cards', 'label' => 'Credit Cards', 'href' => 'credit_cards/cards.php', 'icon' => 'fa-credit-card', 'tone' => 'blue'],
        ['key' => 'bill_entry', 'label' => 'Monthly Bill Entry', 'href' => 'credit_cards/bill_entry.php', 'icon' => 'fa-file-invoice', 'tone' => 'indigo'],
        ['key' => 'bill_history', 'label' => 'Bill History', 'href' => 'credit_cards/bill_history.php', 'icon' => 'fa-history', 'tone' => 'orange'],
        ['key' => 'payment_entry', 'label' => 'Payment Entry', 'href' => 'credit_cards/payment_entry.php', 'icon' => 'fa-rupee-sign', 'tone' => 'green'],
        ['key' => 'payment_history', 'label' => 'Payment History', 'href' => 'credit_cards/payment_history.php', 'icon' => 'fa-receipt', 'tone' => 'teal'],
        ['key' => 'card_ledger', 'label' => 'Card Ledger', 'href' => 'credit_cards/card_ledger.php', 'icon' => 'fa-book', 'tone' => 'purple'],
        ['key' => 'rewards', 'label' => 'Rewards', 'href' => 'credit_cards/rewards.php', 'icon' => 'fa-gift', 'tone' => 'rose'],
        ['key' => 'due_calendar', 'label' => 'Due Calendar', 'href' => 'credit_cards/due_calendar.php', 'icon' => 'fa-calendar-alt', 'tone' => 'amber'],
        ['key' => 'reports', 'label' => 'Reports', 'href' => 'credit_cards/reports.php', 'icon' => 'fa-chart-line', 'tone' => 'sky'],
        ['key' => 'notifications', 'label' => 'Notifications', 'href' => 'credit_cards/notifications.php', 'icon' => 'fa-bell', 'tone' => 'red'],
        ['key' => 'settings', 'label' => 'Settings', 'href' => 'credit_cards/settings.php', 'icon' => 'fa-cog', 'tone' => 'slate'],
    ];

    return array_values(array_filter($items, static function (array $item): bool {
        return ccCreditCardModuleAllowed((string) $item['key']);
    }));
}
