<?php
/**
 * Shared-hosting PDF engines used when headless Chrome cannot run.
 * Dompdf is bundled under admin/crm/lib so a normal code deploy includes it.
 */

function crmQuotationPdfFunctionEnabled(string $name): bool
{
    if (!function_exists($name)) {
        return false;
    }
    $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
    return !in_array($name, $disabled, true);
}

function crmQuotationPdfProcessAvailable(): bool
{
    return crmQuotationPdfFunctionEnabled('proc_open') || crmQuotationPdfFunctionEnabled('exec');
}

function crmQuotationPdfConfig(): array
{
    $config = [
        'chromium_url' => '',
        'chromium_token' => '',
        'chromium_mode' => 'gotenberg',
    ];
    $local = __DIR__ . '/quotation_pdf_config.local.php';
    if (is_file($local)) {
        $loaded = include $local;
        if (is_array($loaded)) {
            $config = array_merge($config, $loaded);
        }
    }
    $envUrl = getenv('QUOTATION_PDF_CHROMIUM_URL');
    if (is_string($envUrl) && $envUrl !== '') {
        $config['chromium_url'] = $envUrl;
    }
    $envToken = getenv('QUOTATION_PDF_CHROMIUM_TOKEN');
    if (is_string($envToken) && $envToken !== '') {
        $config['chromium_token'] = $envToken;
    }
    $config['chromium_url'] = trim((string) $config['chromium_url']);
    $config['chromium_token'] = trim((string) $config['chromium_token']);
    $config['chromium_mode'] = strtolower(trim((string) $config['chromium_mode']));
    return $config;
}

function crmQuotationPdfRemoteChromiumConfigured(): bool
{
    $config = crmQuotationPdfConfig();
    return $config['chromium_url'] !== '' && crmQuotationPdfFunctionEnabled('curl_init');
}

function crmQuotationPdfDompdfRoot(): string
{
    return dirname(__DIR__) . '/lib/dompdf';
}

function crmQuotationPdfLoadDompdf(): bool
{
    if (class_exists('\\Dompdf\\Dompdf')) {
        return true;
    }
    $root = crmQuotationPdfDompdfRoot();
    $vendorAutoload = dirname(__DIR__, 3) . '/vendor/autoload.php';
    if (is_file($vendorAutoload)) {
        require_once $vendorAutoload;
        if (class_exists('\\Dompdf\\Dompdf')) {
            return true;
        }
    }
    if (!is_dir($root . '/dompdf/src')) {
        return false;
    }
    spl_autoload_register(static function ($class) use ($root) {
        $map = [
            'Dompdf\\' => $root . '/dompdf/src/',
            'FontLib\\' => $root . '/dompdf/php-font-lib/src/FontLib/',
            'Svg\\' => $root . '/dompdf/php-svg-lib/src/Svg/',
            'Masterminds\\' => $root . '/masterminds/html5/src/',
            'Sabberworm\\CSS\\' => $root . '/sabberworm/php-css-parser/src/',
        ];
        foreach ($map as $prefix => $dir) {
            if (strpos($class, $prefix) !== 0) {
                continue;
            }
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    });
    foreach (glob($root . '/dompdf/lib/*.php') ?: [] as $libFile) {
        require_once $libFile;
    }
    return class_exists('\\Dompdf\\Dompdf');
}

function crmQuotationPdfReplaceCssVariables(string $html): string
{
    $vars = [];
    if (preg_match_all('/(--[a-zA-Z0-9-]+)\s*:\s*([^;]+);/', $html, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $match) {
            $vars[$match[1]] = trim($match[2]);
        }
    }
    if (!$vars) {
        return $html;
    }
    return (string) preg_replace_callback('/var\(\s*(--[a-zA-Z0-9-]+)\s*(?:,\s*([^)]+))?\)/', static function ($m) use ($vars) {
        if (isset($vars[$m[1]])) {
            return $vars[$m[1]];
        }
        return isset($m[2]) ? trim($m[2]) : '';
    }, $html);
}

function crmQuotationPdfPrepareHtmlForDompdf(string $html): string
{
    $html = crmQuotationPdfPrepareHtmlForChrome($html);
    $html = crmQuotationPdfReplaceCssVariables($html);
    $css = '<style id="q-pdf-dompdf-layout">'
        . 'body,.q-preview-doc{font-family:DejaVu Sans,sans-serif!important;}'
        . '.qp-doc-head-top,.qp-info-card,.qp-travel-details,.qp-acc-grid,.qp-rev-grid,.qp-mem-row,'
        . '.qp-trust-stats,.qp-foot-contacts,.qp-hotel-col-head,.qp-hotel-row-fields,.qp-day-main.has-photo{'
        . 'display:block!important;width:100%!important;}'
        . '.qp-doc-head-top > *,.qp-info-cell,.qp-acc-card,.qp-rev-card,.qp-mem-cell,.qp-trust-stat,'
        . '.qp-foot-cell,.qp-hotel-field,.qp-day-main.has-photo > *{'
        . 'display:inline-block!important;vertical-align:top!important;box-sizing:border-box;}'
        . '.qp-info-card.qp-cols-3 .qp-info-cell{width:32%!important;}'
        . '.qp-info-card.qp-cols-5 .qp-info-cell,.qp-acc-card{width:19%!important;}'
        . '.qp-info-card.qp-cols-6 .qp-info-cell{width:16%!important;}'
        . '.qp-rev-card{width:32%!important;}'
        . '.qp-mem-cell,.qp-trust-stat,.qp-foot-cell{width:24%!important;}'
        . '.qp-day-photo{width:180px!important;}'
        . '.qp-hotel-field{float:left!important;display:block!important;padding-right:4px!important;}'
        . '.qp-hotel-field-city{width:14%!important;}'
        . '.qp-hotel-field-hotel{width:26%!important;}'
        . '.qp-hotel-field-nights{width:7%!important;}'
        . '.qp-hotel-field-room{width:15%!important;}'
        . '.qp-hotel-field-date{width:13%!important;}'
        . '.qp-hotel-field-meals{width:12%!important;}'
        . '.qp-hotel-col-head:after,.qp-hotel-row-fields:after,.qp-doc-head-top:after,.qp-info-card:after{content:"";display:block;clear:both;}'
        . '.qp-doc-head-top > *{float:left!important;width:32%!important;}'
        . '.qp-info-cell{float:left!important;}'
        . '.qp-print-last-page,.qp-last-main,.qp-last-main-inner,.qp-last-foot,.qp-last-foot-inner{'
        . 'display:block!important;height:auto!important;min-height:0!important;max-height:none!important;}'
        . 'img,svg{max-width:100%;}'
        . '</style>';
    if (preg_match('/<\/head>/i', $html)) {
        return (string) preg_replace('/<\/head>/i', $css . '</head>', $html, 1);
    }
    return $css . $html;
}

/**
 * @return array{ok:bool,message?:string,path?:string,bytes?:int}
 */
function crmQuotationPdfRenderWithDompdf(string $html, string $outPdfAbs): array
{
    if (!crmQuotationPdfLoadDompdf()) {
        return ['ok' => false, 'message' => 'The shared-hosting PDF library is not installed.'];
    }
    if (!extension_loaded('dom') || !extension_loaded('mbstring')) {
        return ['ok' => false, 'message' => 'The server is missing a PHP extension required for PDF generation.'];
    }

    $html = crmQuotationPdfPrepareHtmlForDompdf($html);
    $memory = (string) ini_get('memory_limit');
    if ($memory !== '' && $memory !== '-1') {
        $bytes = (int) $memory;
        if (stripos($memory, 'g') !== false) {
            $bytes *= 1024 * 1024 * 1024;
        } elseif (stripos($memory, 'm') !== false) {
            $bytes *= 1024 * 1024;
        } elseif (stripos($memory, 'k') !== false) {
            $bytes *= 1024;
        }
        if ($bytes > 0 && $bytes < 256 * 1024 * 1024) {
            @ini_set('memory_limit', '256M');
        }
    }
    @set_time_limit(180);
    $tempDir = crmQuotationPdfStorageDir() . '/_dompdf';
    if (!is_dir($tempDir)) {
        @mkdir($tempDir, 0775, true);
    }

    $previousDisplayErrors = ini_get('display_errors');
    $previousErrorHandler = set_error_handler(static function () {
        return true;
    });
    ini_set('display_errors', '0');

    try {
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', true);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isFontSubsettingEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->setChroot([
            dirname(__DIR__, 2),
            crmQuotationPdfStorageDir(),
            $tempDir,
        ]);
        $options->setTempDir($tempDir);
        $options->setFontCache($tempDir);

        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();
        $binary = $dompdf->output();
    } catch (Throwable $e) {
        crmQuotationPdfLog('dompdf_exception', ['error' => $e->getMessage()]);
        return ['ok' => false, 'message' => 'The shared-hosting PDF renderer could not build the quotation.'];
    } finally {
        if ($previousErrorHandler !== null) {
            set_error_handler($previousErrorHandler);
        } else {
            restore_error_handler();
        }
        if ($previousDisplayErrors !== false) {
            ini_set('display_errors', (string) $previousDisplayErrors);
        }
    }

    if (!is_string($binary) || strpos($binary, '%PDF') !== 0) {
        return ['ok' => false, 'message' => 'The shared-hosting PDF renderer returned an invalid file.'];
    }
    if (@file_put_contents($outPdfAbs, $binary) === false) {
        return ['ok' => false, 'message' => 'Could not store generated PDF.'];
    }
    return ['ok' => true, 'path' => $outPdfAbs, 'bytes' => (int) filesize($outPdfAbs)];
}

/**
 * @return array{ok:bool,message?:string,path?:string,bytes?:int}
 */
function crmQuotationPdfRenderWithRemoteChromium(string $html, string $outPdfAbs): array
{
    if (!crmQuotationPdfRemoteChromiumConfigured()) {
        return ['ok' => false, 'message' => 'No remote Chromium PDF service is configured.'];
    }
    $config = crmQuotationPdfConfig();
    $html = crmQuotationPdfPrepareHtmlForChrome($html);
    $headers = ['Accept: application/pdf'];
    if ($config['chromium_token'] !== '') {
        $headers[] = 'Authorization: Bearer ' . $config['chromium_token'];
    }

    $ch = curl_init($config['chromium_url']);
    if ($ch === false) {
        return ['ok' => false, 'message' => 'Could not start the remote PDF request.'];
    }

    if ($config['chromium_mode'] === 'browserless' || $config['chromium_mode'] === 'raw') {
        $headers[] = 'Content-Type: application/json';
        $body = json_encode(['html' => $html], JSON_UNESCAPED_UNICODE);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    } else {
        $tmp = crmQuotationPdfStorageDir() . '/_remote_' . bin2hex(random_bytes(6)) . '.html';
        file_put_contents($tmp, $html);
        $body = ['files' => new CURLFile($tmp, 'text/html', 'index.html')];
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 90,
    ]);
    $response = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if (isset($tmp) && is_file($tmp)) {
        @unlink($tmp);
    }

    if (!is_string($response) || $status < 200 || $status >= 300 || strpos($response, '%PDF') !== 0) {
        crmQuotationPdfLog('remote_chromium_failed', [
            'status' => $status,
            'error' => $error,
            'bytes' => is_string($response) ? strlen($response) : 0,
        ]);
        return ['ok' => false, 'message' => 'The remote Chromium PDF service did not return a PDF.'];
    }
    if (@file_put_contents($outPdfAbs, $response) === false) {
        return ['ok' => false, 'message' => 'Could not store generated PDF.'];
    }
    return ['ok' => true, 'path' => $outPdfAbs, 'bytes' => strlen($response)];
}

function crmQuotationPdfHttpProbe(string $url): array
{
    if ($url === '' || !crmQuotationPdfFunctionEnabled('curl_init')) {
        return ['ok' => false, 'status' => 0, 'error' => 'curl unavailable'];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_NOBODY => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
    ]);
    curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    return [
        'ok' => $status > 0,
        'status' => $status,
        'error' => $error,
    ];
}

function crmQuotationPdfLogTail(int $lines = 40): array
{
    $path = crmQuotationPdfStorageDir() . '/pdf_generation.log';
    if (!is_file($path)) {
        return [];
    }
    $raw = (string) @file_get_contents($path);
    if ($raw === '') {
        return [];
    }
    $all = preg_split("/\r\n|\n|\r/", trim($raw)) ?: [];
    $tail = array_slice($all, -$lines);
    return array_map(static function ($line) {
        $line = preg_replace('/[A-Za-z]:\\\\[^\s"]+/', '[path]', $line);
        $line = preg_replace('#/(?:home|var|usr|opt|tmp)/[^\s"]+#', '[path]', (string) $line);
        return $line;
    }, $tail);
}

/**
 * Administrator diagnostic snapshot. Omits filesystem paths and secrets.
 *
 * @return array<string,mixed>
 */
function crmQuotationPdfDiagnostics(bool $probeChrome): array
{
    $chrome = crmQuotationPdfFindChrome();
    $storage = crmQuotationPdfStorageDir();
    $tmp = sys_get_temp_dir();
    $token = bin2hex(random_bytes(8));
    $publicUrl = crmQuotationPdfRenderHtmlUrl($token);
    $loopUrl = crmQuotationPdfRenderHtmlLoopbackUrl($token);

    $chromeProbe = [
        'ran' => false,
        'exit_code' => null,
        'output' => '',
    ];
    if ($probeChrome && $chrome && crmQuotationPdfProcessAvailable()) {
        $chromeProbe['ran'] = true;
        $cmd = escapeshellarg($chrome) . ' --version';
        $output = [];
        $exit = 1;
        if (crmQuotationPdfFunctionEnabled('exec')) {
            @exec($cmd . ' 2>&1', $output, $exit);
        }
        $chromeProbe['exit_code'] = $exit;
        $chromeProbe['output'] = substr(trim(implode("\n", $output)), 0, 300);
    }

    return [
        'php_version' => PHP_VERSION,
        'os' => PHP_OS_FAMILY,
        'sapi' => PHP_SAPI,
        'memory_limit' => (string) ini_get('memory_limit'),
        'max_execution_time' => (string) ini_get('max_execution_time'),
        'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
        'post_max_size' => (string) ini_get('post_max_size'),
        'disable_functions' => (string) ini_get('disable_functions'),
        'open_basedir' => ini_get('open_basedir') !== '' ? 'set' : 'not set',
        'process' => [
            'proc_open' => crmQuotationPdfFunctionEnabled('proc_open'),
            'exec' => crmQuotationPdfFunctionEnabled('exec'),
            'shell_exec' => crmQuotationPdfFunctionEnabled('shell_exec'),
        ],
        'chrome' => [
            'binary_found' => $chrome !== null,
            'usable' => $chrome !== null && crmQuotationPdfProcessAvailable(),
            'chrome_path_configured' => is_string(getenv('CHROME_PATH')) && getenv('CHROME_PATH') !== '',
            'probe' => $chromeProbe,
        ],
        'engines' => [
            'remote_chromium_configured' => crmQuotationPdfRemoteChromiumConfigured(),
            'dompdf_available' => crmQuotationPdfLoadDompdf(),
        ],
        'extensions' => [
            'curl' => extension_loaded('curl'),
            'gd' => extension_loaded('gd'),
            'mbstring' => extension_loaded('mbstring'),
            'dom' => extension_loaded('dom'),
            'xml' => extension_loaded('xml'),
            'zip' => extension_loaded('zip'),
            'openssl' => extension_loaded('openssl'),
            'fileinfo' => extension_loaded('fileinfo'),
        ],
        'directories' => [
            'temp_writable' => is_dir($tmp) && is_writable($tmp),
            'pdf_storage_writable' => is_dir($storage) && is_writable($storage),
            'pdf_log_present' => is_file($storage . '/pdf_generation.log'),
        ],
        'urls' => [
            'public_render' => crmQuotationPdfHttpProbe($publicUrl),
            'loopback_render' => crmQuotationPdfHttpProbe($loopUrl),
            'cdn_hint' => !empty($_SERVER['HTTP_X_PROVIDED_BY']) || !empty($_SERVER['HTTP_X_CDN_CACHE_STATUS']) || !empty($_SERVER['HTTP_CF_RAY']),
        ],
        'log_tail' => crmQuotationPdfLogTail(40),
    ];
}
