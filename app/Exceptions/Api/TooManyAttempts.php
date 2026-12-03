<?php

namespace App\Exceptions\Api;

/** A 429 from the API's rate limiter. */
class TooManyAttempts extends ApiFailed
{
    public function __construct(public readonly ?int $retryAfter = null)
    {
        // A daily limit's wait runs to hours, which reads better than its seconds.
        $wait = match (true) {
            $retryAfter === null || $retryAfter <= 0 => 'Wait a minute and try again.',
            $retryAfter < 120 => "Wait {$retryAfter} seconds and try again.",
            $retryAfter < 7200 => 'Wait '.intdiv($retryAfter + 59, 60).' minutes and try again.',
            default => 'Wait '.intdiv($retryAfter + 3599, 3600).' hours and try again.',
        };

        parent::__construct('http_error', 429, "Too many tries. {$wait}");
    }
}
