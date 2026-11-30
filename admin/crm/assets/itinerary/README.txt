Static Destination Images (first / last itinerary days)
=======================================================

arrival.jpg   → default image for Day 1 (and single-day itineraries)
departure.jpg → default image for the last itinerary day

Replace these JPEG files in place to update defaults globally.

To point at different paths without replacing files, create:
  admin/crm/includes/quotation_itinerary_static_images.local.php

Example:
<?php
return [
    'arrival' => 'crm/assets/itinerary/arrival.jpg',
    'departure' => 'crm/assets/itinerary/departure.jpg',
];
