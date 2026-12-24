<?php
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/../includes/lead_contacts_db.php';

lcRequireAdmin();
lcEnsureContactTables($conn);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    lcJson(false, 'Invalid request.');
}

function lcPostedContactValue($key, $existing, $existingKey = null)
{
    $existingKey = $existingKey ?: $key;
    if (array_key_exists($key, $_POST)) {
        return trim((string) $_POST[$key]);
    }
    return trim((string) ($existing[$existingKey] ?? ''));
}

try {
    $ref = lcContactRefFromRequest();
    $source = $ref['source'];
    $refId = $ref['ref_id'];

    $existing = null;
    if ($source === 'manual' && $refId > 0) {
        $existing = lcGetManualContact($conn, $refId);
        if (!$existing) {
            lcJson(false, 'Contact not found.');
        }
    } elseif ($source === 'lead') {
        if ($refId <= 0 || !lcGetLead($conn, $refId)) {
            lcJson(false, 'Lead not found.');
        }
        $existing = lcGetProfile($conn, $refId);
    }

    $name = trim((string) ($_POST['name'] ?? ''));
    if ($name === '' && $existing) {
        $name = trim(trim((string) ($existing['first_name'] ?? '')) . ' ' . trim((string) ($existing['last_name'] ?? '')));
    }
    if ($name === '' && $source === 'lead' && $refId > 0) {
        $lead = lcGetLead($conn, $refId);
        $name = trim($lead['customer_name'] ?? '');
    }
    if ($name === '') {
        lcJson(false, 'Name is required.');
    }

    $email = lcPostedContactValue('email', $existing);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        lcJson(false, 'A valid email is required.');
    }

    $dobPosted = array_key_exists('date_of_birth', $_POST) ? trim((string) $_POST['date_of_birth']) : null;
    $dob = $dobPosted === null
        ? (string) (($existing['date_of_birth'] ?? '') === '0000-00-00' ? '' : ($existing['date_of_birth'] ?? ''))
        : (string) (lcNullableDate($dobPosted) ?? '');
    if ($dobPosted !== null && $dobPosted !== '' && $dob === '') {
        lcJson(false, 'Enter date of birth as DD/MM/YYYY.');
    }
    if ($dob !== '' && $dob > date('Y-m-d')) {
        lcJson(false, 'Date of birth cannot be a future date.');
    }
    if ($dob !== '' && $dob < '1900-01-01') {
        lcJson(false, 'Enter a valid date of birth.');
    }

    $passportExpiryPosted = array_key_exists('passport_expiry', $_POST) ? trim((string) $_POST['passport_expiry']) : null;
    $passportExpiry = $passportExpiryPosted === null
        ? (string) (($existing['passport_expiry'] ?? '') === '0000-00-00' ? '' : ($existing['passport_expiry'] ?? ''))
        : (string) (lcNullableDate($passportExpiryPosted) ?? '');
    if ($passportExpiryPosted !== null && $passportExpiryPosted !== '' && $passportExpiry === '') {
        lcJson(false, 'Enter passport expiry as DD/MM/YYYY.');
    }

    $title = lcPostedContactValue('title', $existing);
    $mobile = lcPostedContactValue('mobile', $existing);
    $gender = lcPostedContactValue('gender', $existing);
    $nationality = lcPostedContactValue('nationality', $existing);
    $address = array_key_exists('address', $_POST)
        ? trim((string) $_POST['address'])
        : trim((string) ($existing['address_line1'] ?? ''));
    $city = lcPostedContactValue('city', $existing);
    $state = lcPostedContactValue('state', $existing);
    $country = lcPostedContactValue('country', $existing);
    $pincode = lcPostedContactValue('pincode', $existing);
    $idType = array_key_exists('id_type', $_POST)
        ? trim((string) $_POST['id_type'])
        : trim((string) ($existing['id_proof_type'] ?? ''));
    $idNumber = array_key_exists('id_number', $_POST)
        ? trim((string) $_POST['id_number'])
        : trim((string) ($existing['id_proof_number'] ?? ''));
    $passport = array_key_exists('passport_number', $_POST)
        ? trim((string) $_POST['passport_number'])
        : trim((string) ($existing['passport_number'] ?? ''));

    $ageRaw = array_key_exists('age', $_POST)
        ? trim((string) $_POST['age'])
        : trim((string) ($existing['age'] ?? ''));
    $age = '';
    if ($ageRaw !== '' && is_numeric($ageRaw)) {
        $age = (string) max(0, min(120, (int) $ageRaw));
    }
    $type = array_key_exists('type', $_POST)
        ? strtolower(trim((string) $_POST['type']))
        : strtolower(trim((string) ($existing['traveller_type'] ?? '')));
    if (!in_array($type, ['adult', 'child', 'infant'], true)) {
        $type = '';
    }

    $newProfileUploaded = !empty($_FILES['profile_photo']['name'])
        && (int) ($_FILES['profile_photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;

    $profilePhoto = lcUploadProfilePhoto('profile_photo', (string) ($existing['profile_photo'] ?? ''));
    if ($profilePhoto === false) {
        lcJson(false, 'Invalid profile image. Allowed: JPG, PNG, WEBP, GIF (max 5MB).');
    }
    $panPhoto = lcUploadImage('pan_photo', (string) ($existing['photo'] ?? ''));
    if ($panPhoto === false) {
        lcJson(false, 'Invalid PAN photo. Allowed: JPG, PNG, WEBP, GIF, PDF (max 8MB).');
    }
    $aadharPhoto = lcUploadImage('aadhar_photo', (string) ($existing['id_proof_front'] ?? ''));
    if ($aadharPhoto === false) {
        lcJson(false, 'Invalid Aadhar photo.');
    }
    $otherDoc = lcUploadImage('other_document', (string) ($existing['id_proof_back'] ?? ''));
    if ($otherDoc === false) {
        lcJson(false, 'Invalid other document.');
    }
    if (!$newProfileUploaded && !empty($_POST['clear_profile_photo'])) {
        $profilePhoto = '';
    }

    $scan = lcConsumeFamilyScan($_POST['scan_token'] ?? '', $source, $refId);
    if ($scan) {
        $slot = $scan['slot'];
        if ($slot === 'pan' && $panPhoto === '') {
            $panPhoto = $scan['path'];
        } elseif ($aadharPhoto === '') {
            $aadharPhoto = $scan['path'];
        } elseif ($otherDoc === '') {
            $otherDoc = $scan['path'];
        } elseif ($panPhoto === '') {
            $panPhoto = $scan['path'];
        }
        if ($idType === '' && $slot !== '' && $slot !== 'other') {
            $labels = [
                'passport' => 'Passport',
                'aadhaar' => 'Aadhaar Card',
                'pan' => 'PAN Card',
                'visa' => 'Visa',
            ];
            $idType = $labels[$slot] ?? $idType;
        }
    }

    $panPhoto = (string) $panPhoto;
    $profilePhoto = (string) $profilePhoto;
    $aadharPhoto = (string) $aadharPhoto;
    $otherDoc = (string) $otherDoc;

    if ($source === 'manual') {
        if ($existing) {
            $sql = "UPDATE crm_contacts SET
                title=?, first_name=?, last_name='', email=?, mobile=?,
                date_of_birth=NULLIF(?, ''), age=NULLIF(?, ''), traveller_type=?, gender=?, nationality=?,
                address_line1=?, city=?, state=?, country=?, pincode=?,
                id_proof_type=?, id_proof_number=?, passport_number=?, passport_expiry=NULLIF(?, ''),
                photo=?, profile_photo=?, id_proof_front=?, id_proof_back=?
                WHERE id=?";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                lcJson(false, 'Could not prepare update: ' . $conn->error);
            }
            $stmt->bind_param(
                'ssssssssssssssssssssssi',
                $title,
                $name,
                $email,
                $mobile,
                $dob,
                $age,
                $type,
                $gender,
                $nationality,
                $address,
                $city,
                $state,
                $country,
                $pincode,
                $idType,
                $idNumber,
                $passport,
                $passportExpiry,
                $panPhoto,
                $profilePhoto,
                $aadharPhoto,
                $otherDoc,
                $refId
            );
        } else {
            $sql = "INSERT INTO crm_contacts
                (title, first_name, last_name, email, mobile,
                 date_of_birth, age, traveller_type, gender, nationality,
                 address_line1, city, state, country, pincode,
                 id_proof_type, id_proof_number, passport_number, passport_expiry,
                 photo, profile_photo, id_proof_front, id_proof_back)
                VALUES (?,?,'',?,?,NULLIF(?, ''),NULLIF(?, ''),?,?,?,?,?,?,?,?,?,?,?,NULLIF(?, ''),?,?,?,?)";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                lcJson(false, 'Could not prepare save: ' . $conn->error);
            }
            $stmt->bind_param(
                'ssssssssssssssssssssss',
                $title,
                $name,
                $email,
                $mobile,
                $dob,
                $age,
                $type,
                $gender,
                $nationality,
                $address,
                $city,
                $state,
                $country,
                $pincode,
                $idType,
                $idNumber,
                $passport,
                $passportExpiry,
                $panPhoto,
                $profilePhoto,
                $aadharPhoto,
                $otherDoc
            );
        }

        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            lcJson(false, 'Could not save contact. ' . $err);
        }
        if (!$existing) {
            $refId = (int) $stmt->insert_id;
        }
        $stmt->close();

        $scanToken = trim((string) ($_POST['scan_token'] ?? ''));
        if ($scanToken !== '' && isset($_SESSION['lc_family_scans'][$scanToken])) {
            unset($_SESSION['lc_family_scans'][$scanToken]);
        }

        lcJson(true, $existing ? 'Contact updated.' : 'Contact added.', [
            'source' => 'manual',
            'ref_id' => $refId,
            'profile' => lcGetManualContact($conn, $refId),
            'reload' => !$existing,
        ]);
    }

    $leadId = $refId;
    if ($existing) {
        $sql = "UPDATE crm_contact_profiles SET
            title=?, first_name=?, last_name='', email=?, mobile=?,
            date_of_birth=NULLIF(?, ''), age=NULLIF(?, ''), traveller_type=?, gender=?, nationality=?,
            address_line1=?, city=?, state=?, country=?, pincode=?,
            id_proof_type=?, id_proof_number=?, passport_number=?, passport_expiry=NULLIF(?, ''),
            photo=?, profile_photo=?, id_proof_front=?, id_proof_back=?
            WHERE lead_id=?";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            lcJson(false, 'Could not prepare update: ' . $conn->error);
        }
        $stmt->bind_param(
            'ssssssssssssssssssssssi',
            $title,
            $name,
            $email,
            $mobile,
            $dob,
            $age,
            $type,
            $gender,
            $nationality,
            $address,
            $city,
            $state,
            $country,
            $pincode,
            $idType,
            $idNumber,
            $passport,
            $passportExpiry,
            $panPhoto,
            $profilePhoto,
            $aadharPhoto,
            $otherDoc,
            $leadId
        );
    } else {
        $sql = "INSERT INTO crm_contact_profiles
            (lead_id, title, first_name, last_name, email, mobile,
             date_of_birth, age, traveller_type, gender, nationality,
             address_line1, city, state, country, pincode,
             id_proof_type, id_proof_number, passport_number, passport_expiry,
             photo, profile_photo, id_proof_front, id_proof_back)
            VALUES (?, ?, ?, '', ?, ?, NULLIF(?, ''), NULLIF(?, ''), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?, ''), ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            lcJson(false, 'Could not prepare save: ' . $conn->error);
        }
        $stmt->bind_param(
            'issssssssssssssssssssss',
            $leadId,
            $title,
            $name,
            $email,
            $mobile,
            $dob,
            $age,
            $type,
            $gender,
            $nationality,
            $address,
            $city,
            $state,
            $country,
            $pincode,
            $idType,
            $idNumber,
            $passport,
            $passportExpiry,
            $panPhoto,
            $profilePhoto,
            $aadharPhoto,
            $otherDoc
        );
    }

    if (!$stmt->execute()) {
        $err = $stmt->error;
        $stmt->close();
        lcJson(false, 'Could not save profile. ' . $err);
    }
    $stmt->close();

    $scanToken = trim((string) ($_POST['scan_token'] ?? ''));
    if ($scanToken !== '' && isset($_SESSION['lc_family_scans'][$scanToken])) {
        unset($_SESSION['lc_family_scans'][$scanToken]);
    }

    lcSyncLeadGuestDetails($conn, $leadId, $name, $mobile, $email);

    lcJson(true, 'Contact profile saved.', [
        'source' => 'lead',
        'ref_id' => $leadId,
        'profile' => lcGetProfile($conn, $leadId),
        'lead' => [
            'id' => $leadId,
            'customer_name' => $name,
            'customer_phone' => $mobile,
            'customer_email' => $email,
        ],
    ]);
} catch (Throwable $e) {
    lcJson(false, 'Could not save contact: ' . $e->getMessage());
}
