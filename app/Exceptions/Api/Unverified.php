<?php

namespace App\Exceptions\Api;

/**
 * A 403 from sign-in: the password was right, but nobody has proved the email yet. The API
 * issued no token and emailed a fresh code, so the app must not ask again on its own: every
 * call sends another code.
 */
class Unverified extends ApiFailed
{
    /**
     * @param  array<string, mixed>  $setup  The account's setup state, as the API sends it.
     */
    public function __construct(string $message, public readonly array $setup = [])
    {
        parent::__construct('http_error', 403, $message);
    }
}
