<?php

namespace App\Exceptions\Api;

use RuntimeException;

/**
 * The Rust API couldn't do what was asked. This base class covers answers the app doesn't
 * expect (a 5xx, or JSON of the wrong shape); the subclasses cover the cases screens handle.
 */
class ApiFailed extends RuntimeException
{
    /**
     * @param  'unreachable'|'ca_missing'|'http_error'|'bad_payload'  $reason
     */
    public function __construct(
        public readonly string $reason,
        public readonly ?int $status = null,
        string $message = "Koma's server answered with something this app didn't expect.",
    ) {
        parent::__construct($message);
    }
}
