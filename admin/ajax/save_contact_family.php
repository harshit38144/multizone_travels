<?php
require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/../includes/lead_contacts_db.php';
require_once __DIR__ . '/../includes/contact_family_documents.php';

lcRequireAdmin();
lcEnsureContactTables($conn);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    lcJson(false, 'Invalid request.');
}

$ref = lcContactRefFromRequest();
$source = $ref['source'];
$refId = $ref['ref_id'];
$memberId = (int) ($_POST['member_id'] ?? 0);
$relation = trim($_POST['relation'] ?? '');

if ($refId <= 0) {
    lcJson(false, 'Invalid contact.');
}
if ($relation === '' || strcasecmp($relation, 'Self') === 0) {
    lcJson(false, 'Relation is required.');
}

if ($source === 'manual' && !lcGetManualContact($conn, $refId)) {
    lcJson(false, 'Contact not found.');
}
if ($source === 'lead' && !lcGetLead($conn, $refId)) {
    lcJson(false, 'Lead not found.');
}

$name = trim($_POST['name'] ?? '');
if ($name === '') {
    lcJson(false, 'Guest name is required.');
}

$existing = null;
if ($memberId > 0) {
    if ($source === 'manual') {
        $stmt = $conn->prepare("SELECT * FROM crm_contact_family WHERE id = ? AND contact_id = ? LIMIT 1");
        $stmt->bind_param('ii', $memberId, $refId);
    } else {
        $stmt = $conn->prepare("SELECT * FROM crm_contact_family WHERE id = ? AND lead_id = ? AND contact_id = 0 LIMIT 1");
        $stmt->bind_param('ii', $memberId, $refId);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $existing = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$existing) {
        lcJson(false, 'Family member not found.');
    }
}

$title = $existing ? (string) ($existing['title'] ?? '') : trim($_POST['title'] ?? '');
$email = trim($_POST['email'] ?? '');
$mobile = trim($_POST['mobile'] ?? '');
$dob = lcNullableDate($_POST['date_of_birth'] ?? ($_POST['dob'] ?? ''));
$gender = trim($_POST['gender'] ?? '');
$nationality = trim($_POST['nationality'] ?? '');
$address = trim($_POST['address'] ?? ($_POST['address_line1'] ?? ''));
$city = trim($_POST['city'] ?? '');
$state = trim($_POST['state'] ?? '');
$country = trim($_POST['country'] ?? '');
$pincode = trim($_POST['pincode'] ?? '');
$idType = trim($_POST['id_type'] ?? ($_POST['id_proof_type'] ?? ''));
$idNumber = trim($_POST['id_number'] ?? ($_POST['id_proof_number'] ?? ''));
$passport = trim($_POST['passport_number'] ?? '');
$passportExpiry = lcNullableDate($_POST['passport_expiry'] ?? '');

$ageRaw = trim((string) ($_POST['age'] ?? ''));
$age = null;
if ($ageRaw !== '' && is_numeric($ageRaw)) {
    $age = (string) max(0, min(120, (int) $ageRaw));
}
$type = strtolower(trim((string) ($_POST['type'] ?? ($_POST['traveller_type'] ?? ''))));
if (!in_array($type, ['adult', 'child', 'infant'], true)) {
    $type = '';
}

$panPhoto = lcUploadImage('pan_photo', $existing['photo'] ?? '');
if ($panPhoto === false) {
    lcJson(false, 'Invalid PAN photo. Allowed: JPG, PNG, WEBP, GIF, PDF (max 8MB).');
}
$aadharPhoto = lcUploadImage('aadhar_photo', $existing['id_proof_front'] ?? '');
if ($aadharPhoto === false) {
    lcJson(false, 'Invalid Aadhar photo.');
}
$otherDoc = lcUploadImage('other_document', $existing['id_proof_back'] ?? '');
if ($otherDoc === false) {
    lcJson(false, 'Invalid other document.');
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

$lastName = '';
if ($existing) {
    if ($source === 'manual') {
        $sql = "UPDATE crm_contact_family SET
            relation=?, title=?, first_name=?, last_name=?, email=?, mobile=?,
            date_of_birth=?, age=?, traveller_type=?, gender=?, nationality=?,
            address_line1=?, city=?, state=?, country=?, pincode=?,
            id_proof_type=?, id_proof_number=?, passport_number=?, passport_expiry=?,
            photo=?, id_proof_front=?, id_proof_back=?
            WHERE id=? AND contact_id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param(
            'sssssssssssssssssssssssii',
            $relation,
            $title,
            $name,
            $lastName,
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
            $aadharPhoto,
            $otherDoc,
            $memberId,
            $refId
        );
    } else {
        $sql = "UPDATE crm_contact_family SET
            relation=?, title=?, first_name=?, last_name=?, email=?, mobile=?,
            date_of_birth=?, age=?, traveller_type=?, gender=?, nationality=?,
            address_line1=?, city=?, state=?, country=?, pincode=?,
            id_proof_type=?, id_proof_number=?, passport_number=?, passport_expiry=?,
            photo=?, id_proof_front=?, id_proof_back=?
            WHERE id=? AND lead_id=? AND contact_id=0";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param(
            'sssssssssssssssssssssssii',
            $relation,
            $title,
            $name,
            $lastName,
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
            $aadharPhoto,
            $otherDoc,
            $memberId,
            $refId
        );
    }
} else {
    $leadId = $source === 'lead' ? $refId : 0;
    $contactId = $source === 'manual' ? $refId : 0;
    $sql = "INSERT INTO crm_contact_family
        (lead_id, contact_id, relation, title, first_name, last_name, email, mobile,
         date_of_birth, age, traveller_type, gender, nationality, address_line1, city, state, country, pincode,
         id_proof_type, id_proof_number, passport_number, passport_expiry, photo, id_proof_front, id_proof_back)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param(
        'iisssssssssssssssssssssss',
        $leadId,
        $contactId,
        $relation,
        $title,
        $name,
        $lastName,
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
        $aadharPhoto,
        $otherDoc
    );
}

if (!$stmt) {
    lcJson(false, 'Could not prepare save.');
}

if (!$stmt->execute()) {
    $err = $stmt->error;
    $stmt->close();
    lcJson(false, 'Could not save family member. ' . $err);
}
$newId = $existing ? $memberId : (int) $stmt->insert_id;
$stmt->close();

$scanToken = trim((string) ($_POST['scan_token'] ?? ''));
if ($scanToken !== '' && isset($_SESSION['lc_family_scans'][$scanToken])) {
    unset($_SESSION['lc_family_scans'][$scanToken]);
}

$family = $source === 'manual'
    ? lcGetFamilyByContact($conn, $refId)
    : lcGetFamily($conn, $refId);
$family = cfdFamilyWithDocumentCounts($conn, $family);

lcJson(true, $existing ? 'Family member updated.' : 'Family member added.', [
    'member_id' => $newId,
    'family' => $family,
]);
