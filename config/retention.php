<?php

return [

    /*
    |--------------------------------------------------------------------------
    | How long records are kept (days)
    |--------------------------------------------------------------------------
    |
    | Older rows are deleted every night. Without a number they are kept
    | forever. Both tables hold names, IP addresses and browsers of people, so
    | decide on a period that fits your privacy policy.
    |
    */

    // Which user signed in to which client. Only the list of client systems in
    // the admin panel still reads it, for "Last sign-in".
    'sso_tokens' => env('RETAIN_SSO_TOKENS_DAYS') ?: null,

    'audit_logs' => env('RETAIN_AUDIT_LOGS_DAYS') ?: null,

];
