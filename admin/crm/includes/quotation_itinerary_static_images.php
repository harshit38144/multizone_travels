<?php
/**
 * Configurable default Destination Images for first / last itinerary days.
 * Replace the JPEG files under crm/assets/itinerary/ or override paths here.
 */
if (!function_exists('crmQuotationItineraryStaticImages')) {
    function crmQuotationItineraryStaticImages(): array
    {
        // Paths are relative to the admin root (pages use <base href="../">).
        $arrival = 'crm/assets/itinerary/arrival.jpg';
        $departure = 'crm/assets/itinerary/departure.jpg';

        // Optional local overrides without editing callers.
        $overrideFile = __DIR__ . '/quotation_itinerary_static_images.local.php';
        if (is_file($overrideFile)) {
            $local = include $overrideFile;
            if (is_array($local)) {
                if (!empty($local['arrival']) && is_string($local['arrival'])) {
                    $arrival = trim($local['arrival']);
                }
                if (!empty($local['departure']) && is_string($local['departure'])) {
                    $departure = trim($local['departure']);
                }
            }
        }

        return [
            'arrival' => $arrival,
            'departure' => $departure,
        ];
    }
}
