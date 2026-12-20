<?php

require_once __DIR__ . '/credit_card_payment_history_db.php';

function ccCanManageCreditCardRewards(): bool
{
    return isset($_SESSION['role']) && (string) $_SESSION['role'] === '1';
}

function ccRewardTypeCatalog(): array
{
    return [
        'opening' => 'Opening Balance',
        'earned' => 'Earned',
        'redeemed' => 'Redeemed',
        'expired' => 'Expired',
        'adjustment' => 'Adjustment',
        'cashback' => 'Cashback',
    ];
}

function ccRewardTypeLabel($type): string
{
    $catalog = ccRewardTypeCatalog();
    $key = ccRewardNormalizeType($type);
    return $catalog[$key] ?? 'Earned';
}

function ccRewardTypeClass($type): string
{
    $key = ccRewardNormalizeType($type);
    $map = [
        'opening' => 'is-opening',
        'earned' => 'is-earned',
        'redeemed' => 'is-redeemed',
        'expired' => 'is-expired',
        'adjustment' => 'is-adjustment',
        'cashback' => 'is-cashback',
    ];
    return $map[$key] ?? 'is-earned';
}

function ccRewardCardOptions($conn): array
{
    $cards = [];
    foreach (ccFetchCards($conn) as $card) {
        if (($card['status'] ?? '') !== 'active') {
            continue;
        }
        $cards[] = [
            'id' => (int) $card['id'],
            'card_name' => (string) $card['card_name'],
            'bank_name' => (string) $card['bank_name'],
            'last4' => (string) $card['last4'],
            'label' => trim($card['card_name'] . ' · ' . $card['bank_name'] . ' · •••• ' . $card['last4']),
        ];
    }
    return $cards;
}

function ccRewardSelectSql(): string
{
    return 'SELECT r.id, r.org_id, r.card_id, r.bill_id, r.entry_type, r.points, r.cash_value, r.entry_date,
                   r.expiry_date, r.reference_no, r.source, r.notes, r.correction_reason, r.corrected_at,
                   r.corrected_by, r.created_by, r.updated_by, r.created_at, r.updated_at,
                   c.card_name, c.last4, c.card_type, bk.name AS bank_name,
                   b.cycle_year, b.cycle_month, b.bill_date, b.reward_points AS bill_reward_points
            FROM credit_card_rewards r
            INNER JOIN credit_cards c ON c.id = r.card_id
            INNER JOIN credit_card_banks bk ON bk.id = c.bank_id
            LEFT JOIN credit_card_bills b ON b.id = r.bill_id';
}

function ccRewardPayload($conn, array $row): array
{
    $type = ccRewardNormalizeType($row['entry_type'] ?? 'earned');
    $points = (int) ($row['points'] ?? 0);
    $cash = ccMoney($row['cash_value'] ?? 0);
    $year = (int) ($row['cycle_year'] ?? 0);
    $month = (int) ($row['cycle_month'] ?? 0);
    $bankName = (string) ($row['bank_name'] ?? '');
    $billId = (int) ($row['bill_id'] ?? 0);
    $source = (string) ($row['source'] ?? 'manual');
    if ($billId > 0) {
        $source = 'bill';
    }
    $pointsLabel = number_format($points);
    if ($type === 'adjustment' && $points > 0) {
        $pointsLabel = '+' . $pointsLabel;
    }
    return [
        'id' => (int) $row['id'],
        'card_id' => (int) $row['card_id'],
        'bill_id' => $billId,
        'card_name' => (string) ($row['card_name'] ?? ''),
        'bank_name' => $bankName,
        'last4' => str_pad(substr((string) ($row['last4'] ?? ''), -4), 4, '0', STR_PAD_LEFT),
        'card_tone' => ccCardTone($bankName),
        'bank_tone' => ccBankTone($bankName),
        'bank_mark' => ccBankMark($bankName),
        'entry_type' => $type,
        'entry_type_label' => ccRewardTypeLabel($type),
        'entry_type_cls' => ccRewardTypeClass($type),
        'points' => $points,
        'points_label' => $pointsLabel,
        'points_delta' => ccRewardPointsDelta($type, $points),
        'cashback_amount' => $cash,
        'cashback_amount_label' => ccFormatInr($cash),
        'entry_date' => (string) ($row['entry_date'] ?? ''),
        'entry_date_label' => ccFormatDateDmy($row['entry_date'] ?? ''),
        'expiry_date' => (string) ($row['expiry_date'] ?? ''),
        'expiry_date_label' => ccFormatDateDmy($row['expiry_date'] ?? ''),
        'reference_no' => (string) ($row['reference_no'] ?? ''),
        'notes' => (string) ($row['notes'] ?? ''),
        'source' => $source,
        'source_label' => $source === 'bill' ? 'Monthly Bill' : 'Manual Entry',
        'bill_month_label' => ccMonthLabel($year, $month),
        'bill_reward_points' => (int) ($row['bill_reward_points'] ?? 0),
        'correction_reason' => (string) ($row['correction_reason'] ?? ''),
        'corrected_at_label' => !empty($row['corrected_at']) ? date('d/m/Y h:i A', strtotime((string) $row['corrected_at'])) : '',
        'recorded_by' => ccAdminDisplayName($conn, $row['created_by'] ?? 0),
        'can_correct' => ccCanManageCreditCardRewards(),
        'is_bill_linked' => $billId > 0,
    ];
}

function ccFetchRewards($conn): array
{
    $orgId = ccCurrentOrgId();
    $rows = [];
    $sql = ccRewardSelectSql() . ' WHERE r.org_id = ? ORDER BY r.entry_date DESC, r.id DESC';
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('i', $orgId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = ccRewardPayload($conn, $row);
        }
    }
    $stmt->close();
    return $rows;
}

function ccFindReward($conn, $rewardId)
{
    $orgId = ccCurrentOrgId();
    $rewardId = (int) $rewardId;
    if ($rewardId <= 0) {
        return null;
    }
    $sql = ccRewardSelectSql() . ' WHERE r.org_id = ? AND r.id = ? LIMIT 1';
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('ii', $orgId, $rewardId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ? ccRewardPayload($conn, $row) : null;
}

function ccRewardFiltersFromRequest(array $source): array
{
    return [
        'q' => trim((string) ($source['q'] ?? '')),
        'card_id' => (int) ($source['card_id'] ?? 0),
        'date_from' => ccHistoryParseDate($source['date_from'] ?? ''),
        'date_to' => ccHistoryParseDate($source['date_to'] ?? ''),
    ];
}

function ccFilterRewards(array $rewards, array $filters): array
{
    $q = strtolower(trim((string) ($filters['q'] ?? '')));
    $cardId = (int) ($filters['card_id'] ?? 0);
    $from = (string) ($filters['date_from'] ?? '');
    $to = (string) ($filters['date_to'] ?? '');
    $out = [];
    foreach ($rewards as $row) {
        if ($cardId > 0 && (int) $row['card_id'] !== $cardId) {
            continue;
        }
        if ($from !== '' && (string) $row['entry_date'] < $from) {
            continue;
        }
        if ($to !== '' && (string) $row['entry_date'] > $to) {
            continue;
        }
        if ($q !== '') {
            $hay = strtolower(implode(' ', [
                $row['card_name'],
                $row['last4'],
                $row['bank_name'],
                $row['entry_type_label'],
                $row['reference_no'],
                $row['notes'],
                $row['bill_month_label'],
                $row['source_label'],
            ]));
            if (strpos($hay, $q) === false) {
                continue;
            }
        }
        $out[] = $row;
    }
    return $out;
}

function ccRewardAvailablePoints($conn, $cardId, $excludeId = 0): int
{
    $orgId = ccCurrentOrgId();
    $cardId = (int) $cardId;
    $excludeId = (int) $excludeId;
    $sql = 'SELECT entry_type, points FROM credit_card_rewards WHERE org_id = ? AND card_id = ?';
    if ($excludeId > 0) {
        $sql .= ' AND id <> ?';
    }
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return 0;
    }
    if ($excludeId > 0) {
        $stmt->bind_param('iii', $orgId, $cardId, $excludeId);
    } else {
        $stmt->bind_param('ii', $orgId, $cardId);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $balance = 0;
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $balance += ccRewardPointsDelta($row['entry_type'] ?? 'earned', $row['points'] ?? 0);
        }
    }
    $stmt->close();
    return $balance;
}

function ccRewardSummary(array $rewards, $today = null): array
{
    $today = $today ?: date('Y-m-d');
    $horizon = date('Y-m-d', strtotime($today . ' +30 days'));
    $earned = 0;
    $redeemed = 0;
    $opening = 0;
    $expired = 0;
    $adjustments = 0;
    $cashback = 0.0;
    $expiring = 0;
    foreach ($rewards as $row) {
        $type = ccRewardNormalizeType($row['entry_type'] ?? 'earned');
        $points = (int) ($row['points'] ?? 0);
        $cashback += (float) ($row['cashback_amount'] ?? 0);
        if ($type === 'earned') {
            $earned += abs($points);
        } elseif ($type === 'redeemed') {
            $redeemed += abs($points);
        } elseif ($type === 'opening') {
            $opening += abs($points);
        } elseif ($type === 'expired') {
            $expired += abs($points);
        } elseif ($type === 'adjustment') {
            $adjustments += $points;
        }
        $expiry = (string) ($row['expiry_date'] ?? '');
        if ($expiry !== '' && $expiry >= $today && $expiry <= $horizon && in_array($type, ['opening', 'earned'], true)) {
            $expiring += abs($points);
        }
    }
    $available = $opening + $earned - $redeemed - $expired + $adjustments;
    if ($expiring > max(0, $available)) {
        $expiring = max(0, $available);
    }
    return [
        'total_earned' => $earned,
        'total_earned_label' => number_format($earned),
        'total_redeemed' => $redeemed,
        'total_redeemed_label' => number_format($redeemed),
        'available_points' => $available,
        'available_points_label' => number_format($available),
        'expiring_points' => $expiring,
        'expiring_points_label' => number_format($expiring),
        'total_cashback' => round($cashback, 2),
        'total_cashback_label' => ccFormatInr($cashback),
        'opening_points' => $opening,
        'expired_points' => $expired,
        'net_adjustments' => $adjustments,
        'total_records' => count($rewards),
    ];
}

function ccRewardHasOpening($conn, $cardId, $excludeId = 0): bool
{
    $orgId = ccCurrentOrgId();
    $cardId = (int) $cardId;
    $excludeId = (int) $excludeId;
    $sql = "SELECT id FROM credit_card_rewards
            WHERE org_id = ? AND card_id = ? AND entry_type IN ('opening')";
    if ($excludeId > 0) {
        $sql .= ' AND id <> ?';
    }
    $sql .= ' LIMIT 1';
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }
    if ($excludeId > 0) {
        $stmt->bind_param('iii', $orgId, $cardId, $excludeId);
    } else {
        $stmt->bind_param('ii', $orgId, $cardId);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $found = $res && $res->num_rows > 0;
    $stmt->close();
    return $found;
}

function ccValidateRewardInput(array $input, $conn, $rewardId = 0, $existing = null): array
{
    $rewardId = (int) $rewardId;
    $cardId = (int) ($input['card_id'] ?? 0);
    $entryDate = ccHistoryParseDate($input['entry_date'] ?? $input['transaction_date'] ?? '');
    $typeRaw = strtolower(trim((string) ($input['entry_type'] ?? $input['transaction_type'] ?? '')));
    $type = ccRewardNormalizeType($typeRaw);
    $pointsRaw = trim((string) ($input['points'] ?? $input['reward_points'] ?? ''));
    $cashRaw = trim((string) ($input['cashback_amount'] ?? $input['cash_value'] ?? ''));
    $expiryDate = ccHistoryParseDate($input['expiry_date'] ?? '');
    $reference = trim((string) ($input['reference_no'] ?? ''));
    $notes = trim((string) ($input['remarks'] ?? $input['notes'] ?? ''));
    $reason = trim((string) ($input['correction_reason'] ?? ''));

    if ($existing && !empty($existing['is_bill_linked'])) {
        $cardId = (int) $existing['card_id'];
        $typeRaw = 'earned';
        $type = 'earned';
    }

    $card = ccFindCard($conn, $cardId);
    if (!$card) {
        return ['ok' => false, 'message' => 'Select a valid credit card.'];
    }
    if (($card['status'] ?? '') !== 'active' && !$existing) {
        return ['ok' => false, 'message' => 'Rewards can be added only for an active credit card.'];
    }
    $allowedTypes = array_merge(array_keys(ccRewardTypeCatalog()), ['earn', 'redeem', 'expire', 'adjust']);
    if ($typeRaw === '' || !in_array($typeRaw, $allowedTypes, true)) {
        return ['ok' => false, 'message' => 'Select a valid transaction type.'];
    }
    $type = ccRewardNormalizeType($typeRaw);
    if ($entryDate === '') {
        return ['ok' => false, 'message' => 'Enter the reward transaction date as DD/MM/YYYY.'];
    }
    if ($expiryDate !== '' && $expiryDate < $entryDate) {
        return ['ok' => false, 'message' => 'Expiry date cannot be earlier than the transaction date.'];
    }
    if (strlen($reference) > 80) {
        return ['ok' => false, 'message' => 'Reference number is too long.'];
    }
    if (strlen($notes) > 500) {
        return ['ok' => false, 'message' => 'Remarks are too long.'];
    }
    if ($rewardId > 0 && $reason === '') {
        return ['ok' => false, 'message' => 'Enter a correction reason.'];
    }

    $cash = $cashRaw === '' ? 0.0 : ccParseMoney($cashRaw);
    if ($cash === null || $cash < 0) {
        return ['ok' => false, 'message' => 'Cashback amount must be a valid amount.'];
    }

    if ($type === 'cashback') {
        $points = 0;
        if ($cash <= 0) {
            return ['ok' => false, 'message' => 'Enter the cashback amount.'];
        }
    } elseif ($type === 'adjustment') {
        if ($pointsRaw === '' || !preg_match('/^-?\d+$/', $pointsRaw) || (int) $pointsRaw === 0) {
            return ['ok' => false, 'message' => 'Enter adjustment points as a non-zero whole number.'];
        }
        $points = (int) $pointsRaw;
    } else {
        if ($pointsRaw === '' || !preg_match('/^\d+$/', $pointsRaw) || (int) $pointsRaw <= 0) {
            return ['ok' => false, 'message' => 'Enter reward points as a whole number greater than zero.'];
        }
        $points = (int) $pointsRaw;
    }

    if ($type === 'opening' && ccRewardHasOpening($conn, $cardId, $rewardId)) {
        return ['ok' => false, 'message' => 'This card already has an opening balance.'];
    }

    $available = ccRewardAvailablePoints($conn, $cardId, $rewardId);
    $nextAvailable = $available + ccRewardPointsDelta($type, $points);
    if (in_array($type, ['redeemed', 'expired'], true) && abs($points) > $available) {
        return ['ok' => false, 'message' => 'This entry exceeds the available reward points.'];
    }
    if ($nextAvailable < 0) {
        return ['ok' => false, 'message' => 'This entry would make available reward points negative.'];
    }

    return [
        'ok' => true,
        'data' => [
            'card_id' => $cardId,
            'bill_id' => $existing ? (int) ($existing['bill_id'] ?? 0) : 0,
            'entry_type' => $type,
            'points' => $points,
            'cashback_amount' => $cash,
            'entry_date' => $entryDate,
            'expiry_date' => $expiryDate !== '' ? $expiryDate : null,
            'reference_no' => $reference !== '' ? $reference : null,
            'notes' => $notes !== '' ? $notes : null,
            'correction_reason' => $reason !== '' ? $reason : null,
            'source' => ($existing && !empty($existing['is_bill_linked'])) ? 'bill' : 'manual',
        ],
    ];
}

function ccSaveReward($conn, array $data): array
{
    $orgId = ccCurrentOrgId();
    $userId = ccCurrentUserId();
    $cardId = (int) $data['card_id'];
    $type = (string) $data['entry_type'];
    $points = (int) $data['points'];
    $cash = (float) $data['cashback_amount'];
    $entryDate = (string) $data['entry_date'];
    $expiry = $data['expiry_date'];
    $reference = $data['reference_no'];
    $notes = $data['notes'];
    $source = (string) ($data['source'] ?? 'manual');

    $stmt = $conn->prepare(
        'INSERT INTO credit_card_rewards
            (org_id, card_id, bill_id, entry_type, points, cash_value, entry_date, expiry_date, reference_no, source, notes, created_by, updated_by)
         VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    if (!$stmt) {
        return ['ok' => false, 'message' => 'Could not save the reward entry.'];
    }
    $stmt->bind_param(
        'iisidsssssii',
        $orgId,
        $cardId,
        $type,
        $points,
        $cash,
        $entryDate,
        $expiry,
        $reference,
        $source,
        $notes,
        $userId,
        $userId
    );
    if (!$stmt->execute()) {
        $stmt->close();
        return ['ok' => false, 'message' => 'Could not save the reward entry.'];
    }
    $id = (int) $stmt->insert_id;
    $stmt->close();
    $saved = ccFindReward($conn, $id);
    ccWriteAuditLog($conn, 'reward', $id, 'create', null, $saved);
    return ['ok' => true, 'message' => 'Reward entry saved.', 'reward' => $saved];
}

function ccCorrectReward($conn, $rewardId, array $data): array
{
    $orgId = ccCurrentOrgId();
    $userId = ccCurrentUserId();
    $rewardId = (int) $rewardId;
    $before = ccFindReward($conn, $rewardId);
    if (!$before) {
        return ['ok' => false, 'message' => 'Reward entry not found.'];
    }
    $cardId = (int) $data['card_id'];
    $type = (string) $data['entry_type'];
    $points = (int) $data['points'];
    $cash = (float) $data['cashback_amount'];
    $entryDate = (string) $data['entry_date'];
    $expiry = $data['expiry_date'];
    $reference = $data['reference_no'];
    $notes = $data['notes'];
    $reason = (string) $data['correction_reason'];
    $source = (string) ($data['source'] ?? 'manual');

    $stmt = $conn->prepare(
        'UPDATE credit_card_rewards
         SET card_id = ?, entry_type = ?, points = ?, cash_value = ?, entry_date = ?, expiry_date = ?,
             reference_no = ?, source = ?, notes = ?, correction_reason = ?, corrected_at = NOW(),
             corrected_by = ?, updated_by = ?
         WHERE id = ? AND org_id = ? LIMIT 1'
    );
    if (!$stmt) {
        return ['ok' => false, 'message' => 'Could not correct the reward entry.'];
    }
    $stmt->bind_param(
        'isidssssssiiii',
        $cardId,
        $type,
        $points,
        $cash,
        $entryDate,
        $expiry,
        $reference,
        $source,
        $notes,
        $reason,
        $userId,
        $userId,
        $rewardId,
        $orgId
    );
    if (!$stmt->execute()) {
        $stmt->close();
        return ['ok' => false, 'message' => 'Could not correct the reward entry.'];
    }
    $stmt->close();

    if (!empty($before['is_bill_linked']) && (int) $before['bill_id'] > 0) {
        $billId = (int) $before['bill_id'];
        $billUpd = $conn->prepare('UPDATE credit_card_bills SET reward_points = ?, updated_by = ? WHERE id = ? AND org_id = ? LIMIT 1');
        if ($billUpd) {
            $billUpd->bind_param('iiii', $points, $userId, $billId, $orgId);
            $billUpd->execute();
            $billUpd->close();
        }
    }

    $saved = ccFindReward($conn, $rewardId);
    ccWriteAuditLog($conn, 'reward', $rewardId, 'correct', $before, $saved);
    return ['ok' => true, 'message' => 'Reward entry corrected.', 'reward' => $saved];
}

function ccRewardAudit($conn, $rewardId): array
{
    $rows = [];
    $orgId = ccCurrentOrgId();
    $rewardId = (int) $rewardId;
    $stmt = $conn->prepare(
        'SELECT id, action, before_json, after_json, created_by, created_at
         FROM credit_card_audit_logs
         WHERE org_id = ? AND entity_type = \'reward\' AND entity_id = ?
         ORDER BY id ASC'
    );
    if (!$stmt) {
        return $rows;
    }
    $stmt->bind_param('ii', $orgId, $rewardId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = [
                'id' => (int) $row['id'],
                'action' => (string) $row['action'],
                'before' => json_decode((string) ($row['before_json'] ?? ''), true),
                'after' => json_decode((string) ($row['after_json'] ?? ''), true),
                'created_by' => ccAdminDisplayName($conn, $row['created_by'] ?? 0),
                'created_at' => (string) $row['created_at'],
                'created_at_label' => date('d/m/Y h:i A', strtotime($row['created_at'])),
            ];
        }
    }
    $stmt->close();
    return $rows;
}

function ccRewardDetail($conn, $rewardId)
{
    $reward = ccFindReward($conn, $rewardId);
    if (!$reward) {
        return null;
    }
    return [
        'reward' => $reward,
        'card' => ccFindCard($conn, (int) $reward['card_id']),
        'audit' => ccRewardAudit($conn, (int) $reward['id']),
        'available_points' => ccRewardAvailablePoints($conn, (int) $reward['card_id']),
    ];
}

function ccRewardExportHeaders(): array
{
    return [
        'Transaction Date',
        'Card Name',
        'Bank',
        'Last 4 Digits',
        'Transaction Type',
        'Reward Points',
        'Cashback Amount',
        'Expiry Date',
        'Reference Number',
        'Source',
        'Billing Month',
        'Remarks',
        'Recorded By',
    ];
}

function ccRewardExportRows(array $rewards): array
{
    $rows = [];
    foreach ($rewards as $row) {
        $rows[] = [
            (string) ($row['entry_date_label'] ?? ''),
            (string) ($row['card_name'] ?? ''),
            (string) ($row['bank_name'] ?? ''),
            (string) ($row['last4'] ?? ''),
            (string) ($row['entry_type_label'] ?? ''),
            (string) ($row['points'] ?? 0),
            number_format((float) ($row['cashback_amount'] ?? 0), 2, '.', ''),
            (string) ($row['expiry_date_label'] ?? ''),
            (string) ($row['reference_no'] ?? ''),
            (string) ($row['source_label'] ?? ''),
            (string) ($row['bill_month_label'] ?? ''),
            (string) ($row['notes'] ?? ''),
            (string) ($row['recorded_by'] ?? ''),
        ];
    }
    return $rows;
}

function ccBuildRewardsPdf(array $rewards, array $summary): string
{
    $pageWidth = 842;
    $pageHeight = 595;
    $rowHeight = 16;
    $rowsPerPage = 26;
    $chunks = array_chunk($rewards, $rowsPerPage);
    if (!$chunks) {
        $chunks = [[]];
    }

    $objects = [];
    $objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
    $pageIds = [];
    $contentIds = [];
    $nextId = 3;
    foreach ($chunks as $chunk) {
        $pageIds[] = $nextId;
        $contentIds[] = $nextId + 1;
        $nextId += 2;
    }
    $fontId = $nextId;
    $kids = [];
    foreach ($pageIds as $pageId) {
        $kids[] = $pageId . ' 0 R';
    }
    $objects[] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($pageIds) . ' >>';

    foreach ($chunks as $index => $chunk) {
        $pageNo = $index + 1;
        $lines = [];
        $lines[] = 'BT /F1 14 Tf 28 545 Td (' . ccPdfEscape('Credit Card Rewards') . ') Tj ET';
        $lines[] = 'BT /F1 9 Tf 28 528 Td (' . ccPdfEscape('Earned: ' . $summary['total_earned'] . '   Redeemed: ' . $summary['total_redeemed'] . '   Available: ' . $summary['available_points'] . '   Expiring: ' . $summary['expiring_points'] . '   Cashback: Rs. ' . number_format((float) $summary['total_cashback'], 2)) . ') Tj ET';
        $lines[] = 'BT /F1 8 Tf 28 510 Td (' . ccPdfEscape('Date  Card  Last4  Type  Points  Cashback  Expiry  Reference  Source') . ') Tj ET';
        $y = 494;
        if (!$chunk) {
            $lines[] = 'BT /F1 9 Tf 28 ' . $y . ' Td (' . ccPdfEscape('No reward records match the selected filters.') . ') Tj ET';
        }
        foreach ($chunk as $row) {
            $line = sprintf(
                '%s  %s  %s  %s  %s  %s  %s  %s  %s',
                (string) $row['entry_date_label'],
                substr((string) $row['card_name'], 0, 16),
                (string) $row['last4'],
                substr((string) $row['entry_type_label'], 0, 16),
                (string) $row['points'],
                number_format((float) $row['cashback_amount'], 2, '.', ''),
                (string) ($row['expiry_date_label'] ?: '-'),
                substr((string) ($row['reference_no'] ?: '-'), 0, 12),
                substr((string) $row['source_label'], 0, 12)
            );
            $lines[] = 'BT /F1 8 Tf 28 ' . $y . ' Td (' . ccPdfEscape($line) . ') Tj ET';
            $y -= $rowHeight;
        }
        $lines[] = 'BT /F1 8 Tf 28 24 Td (' . ccPdfEscape('Page ' . $pageNo . ' of ' . count($chunks)) . ') Tj ET';
        $stream = implode("\n", $lines);
        $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . $pageWidth . ' ' . $pageHeight . '] /Contents ' . $contentIds[$index] . ' 0 R /Resources << /Font << /F1 ' . $fontId . ' 0 R >> >> >>';
        $objects[] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream";
    }
    $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $i => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n" . $object . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    for ($i = 1; $i <= count($objects); $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
    return $pdf;
}

function ccRewardsPrintHtml(array $rewards, array $summary): string
{
    $rows = '';
    if (!$rewards) {
        $rows = '<tr><td colspan="10">No reward records match the selected filters.</td></tr>';
    }
    foreach ($rewards as $row) {
        $rows .= '<tr>'
            . '<td>' . htmlspecialchars((string) $row['entry_date_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $row['card_name'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $row['last4'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $row['entry_type_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $row['points_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $row['cashback_amount_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) ($row['expiry_date_label'] ?: '—'), ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) ($row['reference_no'] ?: '—'), ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) $row['source_label'], ENT_QUOTES, 'UTF-8') . '</td>'
            . '<td>' . htmlspecialchars((string) ($row['notes'] ?: '—'), ENT_QUOTES, 'UTF-8') . '</td>'
            . '</tr>';
    }

    return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Credit Card Rewards</title>'
        . '<style>body{font-family:Arial,sans-serif;color:#0f172a;padding:24px}h1{margin:0 0 8px;font-size:22px}p{margin:0 0 16px;color:#475569}table{width:100%;border-collapse:collapse}th,td{border:1px solid #e2e8f0;padding:8px;font-size:12px;text-align:left}th{background:#fff1f2}</style>'
        . '</head><body onload="window.print()">'
        . '<h1>Credit Card Rewards</h1>'
        . '<p>Earned: ' . htmlspecialchars($summary['total_earned_label'], ENT_QUOTES, 'UTF-8')
        . ' · Redeemed: ' . htmlspecialchars($summary['total_redeemed_label'], ENT_QUOTES, 'UTF-8')
        . ' · Available: ' . htmlspecialchars($summary['available_points_label'], ENT_QUOTES, 'UTF-8')
        . ' · Expiring: ' . htmlspecialchars($summary['expiring_points_label'], ENT_QUOTES, 'UTF-8')
        . ' · Cashback: ' . htmlspecialchars($summary['total_cashback_label'], ENT_QUOTES, 'UTF-8') . '</p>'
        . '<table><thead><tr><th>Date</th><th>Card Name</th><th>Last 4 Digits</th><th>Type</th><th>Points</th><th>Cashback</th><th>Expiry</th><th>Reference</th><th>Source</th><th>Remarks</th></tr></thead><tbody>'
        . $rows . '</tbody></table></body></html>';
}
