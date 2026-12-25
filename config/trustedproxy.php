<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Only these addresses may say, through X-Forwarded-* headers, who sent a
    | request. Without the setting that is a proxy on this computer; in a
    | container, docker/entrypoint.sh adds the container's own network. Everybody
    | who is on this list can pretend to have another address, and so avoid the
    | sign-in limits and the IP whitelist.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: '127.0.0.1,::1',

];
