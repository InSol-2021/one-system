<?php

return [

    /*
    |--------------------------------------------------------------------------
    | JWT Signing Secret
    |--------------------------------------------------------------------------
    |
    | The secret key used to sign and verify SSO JWTs (HS256). This MUST be
    | provided via the JWT_SECRET environment variable. There is intentionally
    | no fallback value: application code that reads config('jwt.secret') must
    | fail closed (throw) when this is empty so a missing key never silently
    | degrades to a guessable default.
    |
    */

    'secret' => env('JWT_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | Client Session Lifetime (seconds)
    |--------------------------------------------------------------------------
    |
    | Suggested length of the client application's own session. Returned as
    | "expires_at" when a client validates a token. Defaults to 8 hours.
    |
    */

    'ttl' => (int) env('JWT_TTL', 28800),

    /*
    |--------------------------------------------------------------------------
    | SSO Token Redemption Window (seconds)
    |--------------------------------------------------------------------------
    |
    | How long an unused SSO token can be redeemed. A token travels in the
    | redirect URL and is redeemed once, right after the redirect, so this only
    | has to cover a slow connection. Defaults to 5 minutes.
    |
    */

    'redeem_ttl' => (int) env('SSO_TOKEN_TTL', 300),

];
