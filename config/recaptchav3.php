<?php
return [
    'origin' => env('RECAPTCHAV3_ORIGIN', 'https://www.google.com/recaptcha'),
    'sitekey' => env('RECAPTCHAV3_SITEKEY', ''),
    'secret' => env('RECAPTCHAV3_SECRET', ''),
    'locale' => env('RECAPTCHAV3_LOCALE', ''),

    // null = enforce automatically when both keys are set; true/false overrides.
    'enabled' => env('RECAPTCHAV3_ENABLED'),

    // Minimum v3 score (0.0 - 1.0) accepted for the Sign In action.
    'min_score' => env('RECAPTCHAV3_MIN_SCORE', 0.5),
];
