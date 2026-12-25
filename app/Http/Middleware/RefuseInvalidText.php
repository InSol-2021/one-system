<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The database accepts valid UTF-8 only. Without this check, invalid input
 * causes an error halfway through a request, and an invalid browser name keeps
 * the request out of the audit log.
 */
class RefuseInvalidText
{
    public function handle(Request $request, Closure $next): Response
    {
        $input = $request->input();

        array_walk_recursive($input, fn (mixed $value) => abort_if(
            is_string($value) && ! $this->isValid($value), 400, 'The request contains invalid characters.'
        ));

        if ($browser = $request->userAgent()) {
            $request->headers->set('User-Agent', mb_scrub($browser));
        }

        return $next($request);
    }

    private function isValid(string $text): bool
    {
        return mb_check_encoding($text, 'UTF-8') && ! str_contains($text, "\0");
    }
}
