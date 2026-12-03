<?php

namespace App\Exceptions\Api;

/** A 422, with the API's messages for each field it rejected. Screens show them (Screen::act). */
class InvalidInput extends ApiFailed
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(string $message, public readonly array $errors)
    {
        parent::__construct('http_error', 422, $message);
    }
}
