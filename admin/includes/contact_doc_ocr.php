<?php
/**
 * Extract contact details from a business card, screenshot, PDF, or image
 * using the same Gemini upload path as quotation document reading.
 */

require_once __DIR__ . '/../crm/includes/quotation_doc_ocr.php';

function lcContactOcrAvailable(): bool
{
    return qdocAvailable();
}

/** @return list<string> */
function lcContactOcrAllowedExtensions(): array
{
    return ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf'];
}

function lcContactOcrPrompt(): string
{
    $p = "Extract contact details from the attached business card, visiting card, screenshot, PDF, or image.\n";
    $p .= "Return ONLY JSON. Copy values exactly as printed. Do not guess, infer, complete, or invent any field.\n";
    $p .= "If a value is missing, unreadable, or only implied, use an empty string or empty array.\n";
    $p .= "Do not invent a title, gender, date of birth, city, or address from a name, phone code, or company.\n";
    $p .= "Schema:\n";
    $p .= "{\"title\":\"\",\"name\":\"\",\"email\":\"\",\"mobiles\":[\"\"],\"date_of_birth\":\"\",\"gender\":\"\",\"city\":\"\",\"address\":\"\"}\n";
    $p .= "Rules:\n";
    $p .= "- title: only if a salutation is printed (Mr, Mrs, Ms, Miss, Master). Otherwise empty.\n";
    $p .= "- name: the person's full name as printed.\n";
    $p .= "- email: an email address printed on the document.\n";
    $p .= "- mobiles: every phone/mobile number printed, in printed order. Keep digits and a leading + if shown.\n";
    $p .= "- date_of_birth: only if a date of birth is printed. Use DD/MM/YYYY when the day, month, and year are all visible; otherwise empty.\n";
    $p .= "- gender: only if gender is printed. Use Male, Female, or Other. Otherwise empty.\n";
    $p .= "- city: only if a city name is printed.\n";
    $p .= "- address: only the printed street or postal address. Do not append a guessed city or country.\n";
    return $p;
}

function lcContactOcrPrepare(string $absPath, string $mime, string $ext): array
{
    $ext = strtolower($ext);
    $mime = strtolower(trim($mime));
    if ($ext === 'gif' || $mime === 'image/gif') {
        $size = is_file($absPath) ? (int) filesize($absPath) : 0;
        if ($size > qdocInlineSafeBytes()) {
            return [
                'ok' => true,
                'mode' => 'file',
                'mime' => 'image/gif',
                'path' => $absPath,
            ];
        }
        $bytes = @file_get_contents($absPath);
        if ($bytes === false || $bytes === '') {
            return ['ok' => false, 'error' => 'Could not read the uploaded image.'];
        }
        return [
            'ok' => true,
            'mode' => 'inline',
            'mime' => 'image/gif',
            'base64' => base64_encode($bytes),
        ];
    }

    return qdocPrepareUpload($absPath, $mime, $ext);
}

function lcContactOcrCleanText($value, int $maxLen = 190): string
{
    $value = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
    if ($value === '') {
        return '';
    }
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $maxLen);
    }
    return substr($value, 0, $maxLen);
}

function lcContactOcrNormalizeDob(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    $day = 0;
    $month = 0;
    $year = 0;
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m)) {
        $year = (int) $m[1];
        $month = (int) $m[2];
        $day = (int) $m[3];
    } elseif (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/', $value, $m)) {
        $day = (int) $m[1];
        $month = (int) $m[2];
        $year = (int) $m[3];
    } else {
        return '';
    }
    if ($year < 1900 || !checkdate($month, $day, $year)) {
        return '';
    }
    $iso = sprintf('%04d-%02d-%02d', $year, $month, $day);
    if ($iso > date('Y-m-d')) {
        return '';
    }
    return sprintf('%02d/%02d/%04d', $day, $month, $year);
}

/**
 * Keep only values that look like they were printed. Empty means "not present".
 *
 * @return array{title:string,name:string,email:string,mobiles:list<string>,date_of_birth:string,gender:string,city:string,address:string}
 */
function lcContactOcrNormalize(array $raw): array
{
    $title = lcContactOcrCleanText($raw['title'] ?? '', 20);
    $allowedTitles = ['Mr' => 'Mr', 'Mrs' => 'Mrs', 'Ms' => 'Ms', 'Miss' => 'Miss', 'Master' => 'Master'];
    $titleKey = ucfirst(strtolower(rtrim($title, '.')));
    $title = $allowedTitles[$titleKey] ?? '';

    $email = lcContactOcrCleanText($raw['email'] ?? '', 190);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $email = '';
    }

    $mobiles = [];
    $seen = [];
    $list = $raw['mobiles'] ?? [];
    if (!is_array($list)) {
        $list = $list !== '' && $list !== null ? [$list] : [];
    }
    if (!empty($raw['mobile']) && !is_array($raw['mobile'])) {
        $list[] = $raw['mobile'];
    }
    foreach ($list as $item) {
        $phone = lcContactOcrCleanText($item, 40);
        $phone = trim($phone, " \t\n\r\0\x0B,;");
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($phone === '' || strlen($digits) < 6) {
            continue;
        }
        $key = $digits;
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $mobiles[] = $phone;
        if (count($mobiles) >= 8) {
            break;
        }
    }

    $gender = lcContactOcrCleanText($raw['gender'] ?? '', 20);
    $genderMap = ['male' => 'Male', 'female' => 'Female', 'other' => 'Other'];
    $gender = $genderMap[strtolower($gender)] ?? '';

    return [
        'title' => $title,
        'name' => lcContactOcrCleanText($raw['name'] ?? '', 120),
        'email' => $email,
        'mobiles' => $mobiles,
        'date_of_birth' => lcContactOcrNormalizeDob((string) ($raw['date_of_birth'] ?? '')),
        'gender' => $gender,
        'city' => lcContactOcrCleanText($raw['city'] ?? '', 120),
        'address' => lcContactOcrCleanText($raw['address'] ?? '', 255),
    ];
}

function lcContactOcrHasAny(array $data): bool
{
    return $data['name'] !== ''
        || $data['email'] !== ''
        || $data['city'] !== ''
        || $data['address'] !== ''
        || $data['title'] !== ''
        || $data['gender'] !== ''
        || $data['date_of_birth'] !== ''
        || !empty($data['mobiles']);
}

/**
 * @return array{ok:bool,error?:string,result?:array<string,mixed>,model?:string,elapsed_ms?:int,http_code?:int}
 */
function lcContactOcrExtract(string $absPath, string $mime, string $ext): array
{
    if (!lcContactOcrAvailable()) {
        return ['ok' => false, 'error' => 'AI document reading is not enabled. Configure the Gemini key in crm/includes/ai_config.local.php.'];
    }

    $prepared = lcContactOcrPrepare($absPath, $mime, $ext);
    if (empty($prepared['ok'])) {
        return ['ok' => false, 'error' => (string) ($prepared['error'] ?? 'Could not prepare the uploaded file.')];
    }

    $remoteFileName = '';
    if (($prepared['mode'] ?? '') === 'file') {
        $up = qdocGeminiFilesUpload(
            (string) ($prepared['path'] ?? $absPath),
            (string) ($prepared['mime'] ?? $mime),
            'contact-doc-' . date('YmdHis')
        );
        if (empty($up['ok'])) {
            return ['ok' => false, 'error' => (string) ($up['error'] ?? 'Large file upload to AI failed.')];
        }
        $prepared['file_uri'] = (string) ($up['file_uri'] ?? '');
        $remoteFileName = (string) ($up['name'] ?? '');
    }

    $prompt = lcContactOcrPrompt();
    $lastError = 'The document could not be read.';
    $lastCode = 0;
    $mode = (string) ($prepared['mode'] ?? '');
    $timeout = ($mode === 'file') ? 150 : (($mode === 'inline') ? 120 : 75);

    $models = function_exists('crmAiGeminiDocumentModels')
        ? crmAiGeminiDocumentModels()
        : crmAiGeminiModels();
    $models = array_values(array_unique(array_filter(array_map('strval', $models))));
    $models = array_slice($models, 0, 3);

    $started = microtime(true);
    $attempt = 0;
    try {
        foreach ($models as $model) {
            $attempt++;
            if (function_exists('crmAiLog')) {
                crmAiLog('contact_doc_extract_try', ['model' => $model, 'mode' => $mode, 'attempt' => $attempt]);
            }
            $res = qdocCallGeminiOnce($prompt, $prepared, $model, $timeout);
            if (!empty($res['ok']) && is_array($res['data'])) {
                $normalized = lcContactOcrNormalize($res['data']);
                if (function_exists('crmAiLog')) {
                    crmAiLog('contact_doc_extract_ok', [
                        'model' => $model,
                        'ms' => (int) round((microtime(true) - $started) * 1000),
                        'has_name' => $normalized['name'] !== '',
                        'has_email' => $normalized['email'] !== '',
                        'mobile_count' => count($normalized['mobiles']),
                    ]);
                }
                return [
                    'ok' => true,
                    'result' => $normalized,
                    'model' => (string) $model,
                    'elapsed_ms' => (int) round((microtime(true) - $started) * 1000),
                ];
            }
            $err = trim((string) ($res['error'] ?? ''));
            if ($err !== '') {
                $lastError = $err;
            }
            $code = (int) ($res['http_code'] ?? 0);
            $lastCode = $code;
            if (function_exists('crmAiLog')) {
                crmAiLog('contact_doc_extract_fail', [
                    'model' => $model,
                    'http_code' => $code,
                    'error' => qdocPublicError($lastError, $code),
                ]);
            }
            if (in_array($code, [401, 403], true)) {
                break;
            }
            $busy = (function_exists('crmAiIsBusyOverloadError') && crmAiIsBusyOverloadError($lastError))
                || in_array($code, [429, 503], true);
            if ($busy && $attempt < count($models)) {
                usleep((int) (250000 * (2 ** max(0, $attempt - 1))));
            }
            if (!$busy
                && function_exists('crmAiIsTransientGeminiError')
                && !crmAiIsTransientGeminiError($lastError)
                && !in_array($code, [0, 404, 500], true)
            ) {
                break;
            }
        }
    } finally {
        if ($remoteFileName !== '') {
            qdocGeminiFilesDelete($remoteFileName);
        }
    }

    return [
        'ok' => false,
        'error' => qdocPublicError($lastError, $lastCode),
        'http_code' => $lastCode,
        'elapsed_ms' => (int) round((microtime(true) - $started) * 1000),
    ];
}
