<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/** Tells senders apart, for limits and for the audit log. */
final class Sender
{
    /**
     * The address of a request, without the part that its sender can choose: an
     * IPv6 connection usually comes with 2^64 addresses, which count as one.
     */
    public static function network(Request $request): string
    {
        return IpUtils::anonymize((string) $request->ip(), 0, 8);
    }
}
