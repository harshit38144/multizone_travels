<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../includes/quotation_db.php';
require_once __DIR__ . '/../includes/quotation_pdf.php';
require_once __DIR__ . '/../includes/quote_cover_db.php';
require_once __DIR__ . '/../includes/lead_db.php';
require_once __DIR__ . '/../includes/hotel_db.php';

header('Content-Type: application/json; charset=utf-8');

function quotationJson($success, $message, $extra = [])
{
    echo json_encode(array_merge(['success' => (bool) $success, 'message' => (string) $message], $extra));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    quotationJson(false, 'Invalid request method.');
}

if (!isset($conn) || !($conn instanceof mysqli) || $conn->connect_errno) {
    quotationJson(false, 'Database connection failed.');
}

try {
    crmEnsureQuotationTables($conn);

    $saveModeRaw = strtolower(trim((string) ($_POST['save_mode'] ?? 'publish')));
    if (!in_array($saveModeRaw, ['draft', 'autosave', 'publish'], true)) {
        $saveModeRaw = 'publish';
    }
    $saveMode = $saveModeRaw;
    $isDraftSave = $saveMode === 'draft';
    $isAutosave = $saveMode === 'autosave';
    $wizardStep = max(1, min(7, (int) ($_POST['wizard_step'] ?? 1)));

    $guestName = trim($_POST['guest_name'] ?? '');
    if (!$isDraftSave && !$isAutosave && $guestName === '') {
        quotationJson(false, 'Guest name is required.');
    }

    $id = (int) ($_POST['id'] ?? 0);

    $referenceName = trim($_POST['reference_name'] ?? '');
    $mobileNo = trim($_POST['mobile_no'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $destination = trim($_POST['destination'] ?? '');
    $tentativeDate = trim($_POST['tentative_date'] ?? '');
    if ($tentativeDate !== '') {
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $tentativeDate, $m)) {
            $tentativeDate = sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tentativeDate)) {
            $ts = strtotime($tentativeDate);
            $tentativeDate = $ts ? date('Y-m-d', $ts) : '';
        }
    }
    $tentativeDate = ($tentativeDate !== '') ? $tentativeDate : null;
    $nights = max(0, (int) ($_POST['no_of_nights'] ?? 0));
    $adults = max(1, (int) ($_POST['no_of_adults'] ?? 1));
    $children = max(0, (int) ($_POST['no_of_children'] ?? 0));
    $infants = max(0, (int) ($_POST['no_of_infants'] ?? 0));

    function quotationNormalizeJson($raw, $fallback)
    {
        if (is_array($raw)) {
            $encoded = json_encode($raw, JSON_UNESCAPED_UNICODE);
            return ($encoded === false || $encoded === null) ? $fallback : $encoded;
        }
        if (!is_string($raw) || $raw === '') {
            return $fallback;
        }
        $decoded = json_decode($raw, true);
        if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
            return $fallback;
        }
        $encoded = json_encode($decoded, JSON_UNESCAPED_UNICODE);
        return ($encoded === false || $encoded === null) ? $fallback : $encoded;
    }

    function quotationJsonIsEffectivelyEmpty($json)
    {
        $json = trim((string) $json);
        if ($json === '' || $json === '[]' || $json === '{}' || $json === 'null') {
            return true;
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return $json === '';
        }
        if (isset($decoded['categories']) && is_array($decoded['categories'])) {
            return count($decoded['categories']) === 0;
        }
        if (isset($decoded['options']) && is_array($decoded['options'])) {
            return count($decoded['options']) === 0;
        }

        return count($decoded) === 0;
    }

    $flightsJson = quotationNormalizeJson($_POST['flights_json'] ?? '', '[]');
    $hotelsJson = quotationNormalizeJson($_POST['hotels_json'] ?? '', '[]');
    $destinationName = trim((string) ($_POST['destination'] ?? ''));
    $hotelsDecoded = json_decode($hotelsJson, true);
    if (is_array($hotelsDecoded)) {
        // Support legacy flat hotel arrays and new category options shape.
        if (isset($hotelsDecoded['categories']) && is_array($hotelsDecoded['categories'])) {
            foreach ($hotelsDecoded['categories'] as &$hotelCategory) {
                if (!is_array($hotelCategory)) {
                    continue;
                }
                $optionStar = (int) ($hotelCategory['option_star'] ?? 0);
                $hotelCategory['option_star'] = ($optionStar >= 1 && $optionStar <= 5) ? $optionStar : '';
                $catHotels = $hotelCategory['hotels'] ?? [];
                if (!is_array($catHotels)) {
                    $catHotels = [];
                }
                $hotelCategory['hotels'] = crmSyncManualQuotationHotelsToMaster($conn, $catHotels, $destinationName);
            }
            unset($hotelCategory);
            $hotelsJson = json_encode($hotelsDecoded, JSON_UNESCAPED_UNICODE);
        } else {
            $hotelsDecoded = crmSyncManualQuotationHotelsToMaster($conn, $hotelsDecoded, $destinationName);
            $hotelsJson = json_encode($hotelsDecoded, JSON_UNESCAPED_UNICODE);
        }
    }
    $itineraryJson = quotationNormalizeJson($_POST['itinerary_json'] ?? '', '[]');
    $costSheetJson = quotationNormalizeJson($_POST['cost_sheet_json'] ?? '', '{}');

    $inclusion = (string) ($_POST['inclusion'] ?? '');
    $exclusion = (string) ($_POST['exclusion'] ?? '');
    $paymentPolicy = (string) ($_POST['payment_policy'] ?? '');
    $cancellationPolicy = (string) ($_POST['cancellation_policy'] ?? '');
    $termsConditions = (string) ($_POST['terms_conditions'] ?? '');
    $otherDetails = (string) ($_POST['other_details'] ?? '');

    $totalCost = (float) ($_POST['total_cost'] ?? 0);
    $profitType = ($_POST['profit_type'] ?? 'percent') === 'amount' ? 'amount' : 'percent';
    $profitValue = (float) ($_POST['profit_value'] ?? 0);
    $packageTotal = (float) ($_POST['package_total'] ?? 0);
    $pricePerAdult = (float) ($_POST['price_per_adult'] ?? 0);
    $quotationTotal = (float) ($_POST['quotation_total'] ?? 0);
    $withoutItinerary = !empty($_POST['without_itinerary']) ? 1 : 0;
    $hideGstNote = !empty($_POST['hide_gst_note']) ? 1 : 0;

    $quotationPostedSectionEnabled = static function (string $key): int {
        if (!array_key_exists($key, $_POST)) {
            return 1;
        }
        $raw = $_POST[$key];
        if (is_array($raw)) {
            $raw = end($raw);
        }
        $raw = is_string($raw) ? strtolower(trim($raw)) : $raw;
        if ($raw === 0 || $raw === '0' || $raw === false || $raw === 'false' || $raw === 'off' || $raw === '') {
            return 0;
        }

        return 1;
    };
    $sectionFlightsEnabled = $quotationPostedSectionEnabled('section_flights_enabled');
    $sectionHotelsEnabled = $quotationPostedSectionEnabled('section_hotels_enabled');
    $sectionItineraryEnabled = $quotationPostedSectionEnabled('section_itinerary_enabled');

    $quotationPersistSectionEnabledFlags = static function (mysqli $conn, int $quotationId, int $flightsOn, int $hotelsOn, int $itinOn): void {
        if ($quotationId <= 0) {
            return;
        }
        $stmt = $conn->prepare(
            'UPDATE `crm_quotations`
             SET `section_flights_enabled` = ?, `section_hotels_enabled` = ?, `section_itinerary_enabled` = ?
             WHERE `id` = ?'
        );
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('iiii', $flightsOn, $hotelsOn, $itinOn, $quotationId);
        $stmt->execute();
        $stmt->close();
    };
    $coverPageId = max(0, (int) ($_POST['cover_page_id'] ?? 0));
    $coverPageImage = trim((string) ($_POST['cover_page_image'] ?? ''));
    crmEnsureQuoteCoverPagesTable($conn);
    if ($coverPageId > 0) {
        $coverRow = crmQuoteCoverFind($conn, $coverPageId);
        if ($coverRow) {
            $coverPageImage = crmQuoteCoverPublicImage((string) ($coverRow['image_path'] ?? ''));
        } else {
            $coverPageImage = crmQuoteCoverPublicImage($coverPageImage);
            if ($coverPageImage === '') {
                $coverPageId = 0;
            }
        }
    } else {
        $coverPageImage = '';
    }

    $persistQuotationCover = static function (mysqli $conn, int $quotationId, int $coverPageId, string $coverPageImage): array {
        $prevId = 0;
        $prevImage = '';
        $prevDesign = '';
        $version = 1;
        $coverDesign = $coverPageId > 0 ? crmQuoteCoverGetDesignJson($conn, $coverPageId) : '';
        $prevStmt = $conn->prepare('SELECT `version`, `cover_page_id`, `cover_page_image`, `cover_page_design` FROM `crm_quotations` WHERE `id` = ? LIMIT 1');
        if ($prevStmt) {
            $prevStmt->bind_param('i', $quotationId);
            if ($prevStmt->execute()) {
                $prevRes = $prevStmt->get_result();
                $prevRow = $prevRes ? $prevRes->fetch_assoc() : null;
                if ($prevRow) {
                    $version = max(1, (int) ($prevRow['version'] ?? 1));
                    $prevId = (int) ($prevRow['cover_page_id'] ?? 0);
                    $prevImage = (string) ($prevRow['cover_page_image'] ?? '');
                    $prevDesign = (string) ($prevRow['cover_page_design'] ?? '');
                }
            }
            $prevStmt->close();
        }
        $upd = $conn->prepare('UPDATE `crm_quotations` SET `cover_page_id` = ?, `cover_page_image` = ?, `cover_page_design` = ? WHERE `id` = ? LIMIT 1');
        if ($upd) {
            $upd->bind_param('issi', $coverPageId, $coverPageImage, $coverDesign, $quotationId);
            $upd->execute();
            $upd->close();
        }
        return [
            'version' => $version,
            'changed' => $prevId !== $coverPageId || $prevImage !== $coverPageImage || $prevDesign !== $coverDesign,
        ];
    };

    $createdById = (int) ($_SESSION['id'] ?? 0);
    $createdByName = isset($_SESSION['name']) ? trim((string) $_SESSION['name']) : '';
    if ($createdByName === '') {
        $createdByName = null;
    }

    $leadIdPost = max(0, (int) ($_POST['lead_id'] ?? 0));
    $editFromVersion = max(0, (int) ($_POST['edit_from_version'] ?? 0));
    $versionAction = strtolower(trim((string) ($_POST['version_action'] ?? '')));
    $updateCurrentVersion = $versionAction === 'current';

    // Autosave keeps the existing status (never demotes published → draft, never publishes).
    $newStatus = ($isDraftSave || $isAutosave) ? 'draft' : 'published';

    // Quotations must be linked by explicit Lead ID only (never phone/email/name matching).

    // If client still has no quotation id (create mode / race with autosave), reuse the
    // existing row for this lead instead of inserting a duplicate UID.
    // CRITICAL: never let a fresh Create page autosave/draft clobber a published quotation.
    if ($id <= 0 && $leadIdPost > 0) {
        $existingId = 0;
        $existingStatus = '';
        $findStmt = $conn->prepare('SELECT `id`, `status` FROM `crm_quotations` WHERE `lead_id` = ? ORDER BY `id` DESC LIMIT 1');
        if ($findStmt) {
            $findStmt->bind_param('i', $leadIdPost);
            if ($findStmt->execute()) {
                $findRes = $findStmt->get_result();
                $findRow = $findRes ? $findRes->fetch_assoc() : null;
                $existingId = $findRow ? (int) ($findRow['id'] ?? 0) : 0;
                $existingStatus = strtolower(trim((string) ($findRow['status'] ?? '')));
            }
            $findStmt->close();
        }
        if ($existingStatus === '0' || $existingStatus === '') {
            $existingStatus = 'draft';
        }
        if ($existingId > 0) {
            if (($isAutosave || $isDraftSave) && $existingStatus === 'published') {
                quotationJson(true, $isAutosave
                    ? 'Autosave skipped — published quotation already exists for this lead.'
                    : 'A published quotation already exists for this lead. Open Edit Quotation to continue.', [
                    'id' => $existingId,
                    'status' => 'published',
                    'lead_id' => $leadIdPost,
                    'skipped_overwrite' => 1,
                    'autosave' => $isAutosave ? 1 : 0,
                ]);
            }
            $id = $existingId;
        }
    }

    if ($id > 0) {
        $currentVersionBeforeSave = 1;
        $currentStatus = 'published';
        $verCheck = $conn->prepare('SELECT `version`, `status` FROM `crm_quotations` WHERE `id` = ? LIMIT 1');
        if ($verCheck) {
            $verCheck->bind_param('i', $id);
            if ($verCheck->execute()) {
                $verRes = $verCheck->get_result();
                $verRow = $verRes ? $verRes->fetch_assoc() : null;
                $currentVersionBeforeSave = max(1, (int) ($verRow['version'] ?? 1));
                $currentStatus = (string) ($verRow['status'] ?? 'published');
            }
            $verCheck->close();
        }

        // Repair legacy/corrupt status values produced by a prior bind_param type bug ("0").
        if ($currentStatus === '0' || $currentStatus === '') {
            $currentStatus = 'draft';
        }

        if ($isAutosave) {
            $newStatus = ($currentStatus === 'draft') ? 'draft' : 'published';
        }

        if (!$isDraftSave && !$isAutosave && $editFromVersion > 0 && $editFromVersion >= $currentVersionBeforeSave) {
            quotationJson(false, 'Please open the current quotation version to save changes.');
        }

        // Autosave must never wipe previously persisted structured JSON with empty payloads
        // (e.g. Create tab restored after publish while flights UI is still empty).
        if ($isAutosave) {
            $preserveStmt = $conn->prepare(
                'SELECT `flights_json`, `hotels_json`, `itinerary_json`, `cost_sheet_json`,
                        `inclusion`, `exclusion`, `payment_policy`, `cancellation_policy`,
                        `terms_conditions`, `other_details`
                 FROM `crm_quotations` WHERE `id` = ? LIMIT 1'
            );
            if ($preserveStmt) {
                $preserveStmt->bind_param('i', $id);
                if ($preserveStmt->execute()) {
                    $preserveRes = $preserveStmt->get_result();
                    $prevRow = $preserveRes ? $preserveRes->fetch_assoc() : null;
                    if (is_array($prevRow)) {
                        if (quotationJsonIsEffectivelyEmpty($flightsJson) && !quotationJsonIsEffectivelyEmpty((string) ($prevRow['flights_json'] ?? ''))) {
                            $flightsJson = (string) $prevRow['flights_json'];
                        }
                        if (quotationJsonIsEffectivelyEmpty($hotelsJson) && !quotationJsonIsEffectivelyEmpty((string) ($prevRow['hotels_json'] ?? ''))) {
                            $hotelsJson = (string) $prevRow['hotels_json'];
                        }
                        if (quotationJsonIsEffectivelyEmpty($itineraryJson) && !quotationJsonIsEffectivelyEmpty((string) ($prevRow['itinerary_json'] ?? ''))) {
                            $itineraryJson = (string) $prevRow['itinerary_json'];
                        }
                        if (quotationJsonIsEffectivelyEmpty($costSheetJson) && !quotationJsonIsEffectivelyEmpty((string) ($prevRow['cost_sheet_json'] ?? ''))) {
                            $costSheetJson = (string) $prevRow['cost_sheet_json'];
                        }
                        $textFields = [
                            'inclusion' => $inclusion,
                            'exclusion' => $exclusion,
                            'payment_policy' => $paymentPolicy,
                            'cancellation_policy' => $cancellationPolicy,
                            'terms_conditions' => $termsConditions,
                            'other_details' => $otherDetails,
                        ];
                        foreach ($textFields as $col => $incomingHtml) {
                            $incoming = trim(html_entity_decode(strip_tags((string) $incomingHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                            $existing = trim(html_entity_decode(strip_tags((string) ($prevRow[$col] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                            if ($incoming !== '' || $existing === '') {
                                continue;
                            }
                            if ($col === 'inclusion') {
                                $inclusion = (string) $prevRow[$col];
                            } elseif ($col === 'exclusion') {
                                $exclusion = (string) $prevRow[$col];
                            } elseif ($col === 'payment_policy') {
                                $paymentPolicy = (string) $prevRow[$col];
                            } elseif ($col === 'cancellation_policy') {
                                $cancellationPolicy = (string) $prevRow[$col];
                            } elseif ($col === 'terms_conditions') {
                                $termsConditions = (string) $prevRow[$col];
                            } elseif ($col === 'other_details') {
                                $otherDetails = (string) $prevRow[$col];
                            }
                        }
                    }
                }
                $preserveStmt->close();
            }
        }

        $wasDraft = $currentStatus === 'draft';
        $shouldArchive = !$isDraftSave && !$isAutosave && !$wasDraft && !$updateCurrentVersion;
        $useTxn = !$isAutosave && !$isDraftSave;
        if ($useTxn) {
            $conn->begin_transaction();
        }

        try {
            if ($shouldArchive) {
                $alreadyArchived = false;
                $archCheck = $conn->prepare('SELECT `id` FROM `crm_quotation_versions` WHERE `quotation_id` = ? AND `version` = ? LIMIT 1');
                if ($archCheck) {
                    $archCheck->bind_param('ii', $id, $currentVersionBeforeSave);
                    if ($archCheck->execute()) {
                        $archRes = $archCheck->get_result();
                        $alreadyArchived = $archRes && $archRes->fetch_assoc();
                    }
                    $archCheck->close();
                }
                if (!$alreadyArchived) {
                    crmQuotationArchiveCurrentVersion($conn, $id);
                }
            }

            $versionSql = $shouldArchive ? ', `version` = `version` + 1' : '';

            $sql = "UPDATE `crm_quotations` SET
                `guest_name`=?, `reference_name`=?, `mobile_no`=?, `email`=?, `destination`=?, `tentative_date`=?,
                `no_of_nights`=?, `no_of_adults`=?, `no_of_children`=?, `no_of_infants`=?,
                `flights_json`=?, `hotels_json`=?, `itinerary_json`=?,
                `inclusion`=?, `exclusion`=?, `payment_policy`=?, `cancellation_policy`=?, `terms_conditions`=?, `other_details`=?,
                `cost_sheet_json`=?, `total_cost`=?, `profit_type`=?, `profit_value`=?, `package_total`=?,
                `price_per_adult`=?, `quotation_total`=?, `without_itinerary`=?, `hide_gst_note`=?,
                `status`=?, `wizard_step`=?" . $versionSql . "
                WHERE `id`=?";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new RuntimeException('Could not prepare update. ' . $conn->error);
            }
            // Types: 6s + 4i + 10s + d + s + 4d + 2i + status(s) + wizard(i) + id(i)
            $stmt->bind_param(
                'ssssssiiiissssssssssdsddddiisii',
                $guestName,
                $referenceName,
                $mobileNo,
                $email,
                $destination,
                $tentativeDate,
                $nights,
                $adults,
                $children,
                $infants,
                $flightsJson,
                $hotelsJson,
                $itineraryJson,
                $inclusion,
                $exclusion,
                $paymentPolicy,
                $cancellationPolicy,
                $termsConditions,
                $otherDetails,
                $costSheetJson,
                $totalCost,
                $profitType,
                $profitValue,
                $packageTotal,
                $pricePerAdult,
                $quotationTotal,
                $withoutItinerary,
                $hideGstNote,
                $newStatus,
                $wizardStep,
                $id
            );
            if (!$stmt->execute()) {
                $err = $stmt->error;
                $stmt->close();
                throw new RuntimeException('Could not update quotation. ' . $err);
            }
            $stmt->close();

            $quotationPersistSectionEnabledFlags($conn, $id, $sectionFlightsEnabled, $sectionHotelsEnabled, $sectionItineraryEnabled);

            $coverSave = $persistQuotationCover($conn, $id, $coverPageId, $coverPageImage);

            if ($leadIdPost > 0) {
                $linkStmt = $conn->prepare('UPDATE `crm_quotations` SET `lead_id` = ? WHERE `id` = ? AND (`lead_id` IS NULL OR `lead_id` = 0)');
                if ($linkStmt) {
                    $linkStmt->bind_param('ii', $leadIdPost, $id);
                    $linkStmt->execute();
                    $linkStmt->close();
                }
                crmQuotationSyncUidFromLead($conn, $id, $leadIdPost);
            }

            $uid = '';
            $version = 1;
            $savedLeadId = $leadIdPost;
            $uidStmt = $conn->prepare('SELECT `quotation_uid`, `version`, `lead_id` FROM `crm_quotations` WHERE `id` = ? LIMIT 1');
            if ($uidStmt) {
                $uidStmt->bind_param('i', $id);
                if ($uidStmt->execute()) {
                    $uidRes = $uidStmt->get_result();
                    $uidRow = $uidRes ? $uidRes->fetch_assoc() : null;
                    $uid = $uidRow ? (string) $uidRow['quotation_uid'] : '';
                    $version = $uidRow ? max(1, (int) ($uidRow['version'] ?? 1)) : 1;
                    if ($uidRow && (int) ($uidRow['lead_id'] ?? 0) > 0) {
                        $savedLeadId = (int) $uidRow['lead_id'];
                    }
                }
                $uidStmt->close();
            }

            // Lead stage New Lead → Quoted only after a successful publish (not draft/autosave).
            if ($leadIdPost > 0 && !$isAutosave && !$isDraftSave) {
                crmLeadSyncFeatureStageForLead($conn, $leadIdPost);
            }

            if ($useTxn) {
                $conn->commit();
            }
        } catch (Throwable $txnEx) {
            if ($useTxn) {
                $conn->rollback();
            }
            quotationJson(false, $txnEx->getMessage());
        }

        if (!empty($coverSave['changed'])) {
            crmQuotationPdfInvalidateVersion($conn, $id, (int) ($coverSave['version'] ?? $version ?? 1));
        }

        if ($isAutosave) {
            quotationJson(true, 'Autosaved.', [
                'id' => $id,
                'quotation_uid' => $uid,
                'status' => $newStatus,
                'wizard_step' => $wizardStep,
                'version' => $version,
                'lead_id' => $savedLeadId,
                'autosave' => 1,
            ]);
        }

        if ($isDraftSave) {
            quotationJson(true, 'Draft saved. You can continue later from the Quotations list.', [
                'id' => $id,
                'quotation_uid' => $uid,
                'status' => 'draft',
                'wizard_step' => $wizardStep,
                'lead_id' => $savedLeadId,
            ]);
        }

        $successMessage = 'Quotation saved successfully.';
        if ($wasDraft) {
            $successMessage = 'Draft published successfully.';
        } elseif ($editFromVersion > 0 && $editFromVersion < $currentVersionBeforeSave) {
            $successMessage = 'New version v' . $version . ' created from past version v' . $editFromVersion . '.';
        } elseif ($version > 1) {
            $successMessage = 'Quotation updated to version v' . $version . '.';
        }

        quotationJson(true, $successMessage, [
            'id' => $id,
            'quotation_uid' => $uid,
            'version' => $version ?? 1,
            'status' => 'published',
            'lead_id' => $savedLeadId,
            'edited_from_version' => $editFromVersion > 0 ? $editFromVersion : null,
        ]);
    }

    if ($leadIdPost > 0) {
        $leadUid = crmQuotationLeadUid($conn, $leadIdPost);
        if ($leadUid !== '' && !crmQuotationUidAvailable($conn, $leadUid, 0)) {
            quotationJson(false, 'A quotation already exists for this lead (' . $leadUid . ').');
        }
    }

    $uid = crmResolveQuotationUid($conn, $leadIdPost);
    $insertTxn = !$isAutosave && !$isDraftSave;
    if ($insertTxn) {
        $conn->begin_transaction();
    }

    try {
        $sql = "INSERT INTO `crm_quotations`
            (`quotation_uid`, `lead_id`, `version`, `status`, `wizard_step`, `guest_name`, `reference_name`, `mobile_no`, `email`, `destination`, `tentative_date`,
             `no_of_nights`, `no_of_adults`, `no_of_children`, `no_of_infants`,
             `flights_json`, `hotels_json`, `itinerary_json`,
             `inclusion`, `exclusion`, `payment_policy`, `cancellation_policy`, `terms_conditions`, `other_details`,
             `cost_sheet_json`, `total_cost`, `profit_type`, `profit_value`, `package_total`,
             `price_per_adult`, `quotation_total`, `without_itinerary`, `hide_gst_note`,
             `created_by_id`, `created_by_name`)
            VALUES (?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Could not prepare save. ' . $conn->error);
        }
        $leadIdInsert = $leadIdPost > 0 ? $leadIdPost : null;
        $stmt->bind_param(
            'sisissssssiiiissssssssssdsddddiiis',
            $uid,
            $leadIdInsert,
            $newStatus,
            $wizardStep,
            $guestName,
            $referenceName,
            $mobileNo,
            $email,
            $destination,
            $tentativeDate,
            $nights,
            $adults,
            $children,
            $infants,
            $flightsJson,
            $hotelsJson,
            $itineraryJson,
            $inclusion,
            $exclusion,
            $paymentPolicy,
            $cancellationPolicy,
            $termsConditions,
            $otherDetails,
            $costSheetJson,
            $totalCost,
            $profitType,
            $profitValue,
            $packageTotal,
            $pricePerAdult,
            $quotationTotal,
            $withoutItinerary,
            $hideGstNote,
            $createdById,
            $createdByName
        );

        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Could not save quotation. ' . $err);
        }
        $newId = (int) $stmt->insert_id;
        $stmt->close();

        $quotationPersistSectionEnabledFlags($conn, $newId, $sectionFlightsEnabled, $sectionHotelsEnabled, $sectionItineraryEnabled);

        $persistQuotationCover($conn, $newId, $coverPageId, $coverPageImage);

        // Lead stage New Lead → Quoted only after a successful publish (not draft/autosave).
        if ($leadIdPost > 0 && !$isAutosave && !$isDraftSave) {
            crmLeadSyncFeatureStageForLead($conn, $leadIdPost);
        }

        if ($insertTxn) {
            $conn->commit();
        }
    } catch (Throwable $insertEx) {
        if ($insertTxn) {
            $conn->rollback();
        }
        quotationJson(false, $insertEx->getMessage());
    }

    if ($isAutosave) {
        quotationJson(true, 'Autosaved.', [
            'id' => $newId,
            'quotation_uid' => $uid,
            'status' => 'draft',
            'wizard_step' => $wizardStep,
            'lead_id' => $leadIdPost,
            'autosave' => 1,
        ]);
    }

    if ($isDraftSave) {
        quotationJson(true, 'Draft saved. You can continue later from the Quotations list.', [
            'id' => $newId,
            'quotation_uid' => $uid,
            'status' => 'draft',
            'wizard_step' => $wizardStep,
            'lead_id' => $leadIdPost,
        ]);
    }

    quotationJson(true, 'Quotation saved successfully.', [
        'id' => $newId,
        'quotation_uid' => $uid,
        'status' => 'published',
        'version' => 1,
        'lead_id' => $leadIdPost,
    ]);
} catch (Throwable $e) {
    quotationJson(false, 'Save failed: ' . $e->getMessage());
}
