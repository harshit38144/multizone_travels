<?php
/**
 * Optional Chromium PDF service for hosts that cannot run Chrome locally.
 * Copy to quotation_pdf_config.local.php and fill in the service URL.
 * The local file is gitignored.
 */
return [
    // Example: https://pdf.example.com/forms/chromium/convert/html
    'chromium_url' => '',
    'chromium_token' => '',
    // gotenberg | browserless | raw
    'chromium_mode' => 'gotenberg',
];
