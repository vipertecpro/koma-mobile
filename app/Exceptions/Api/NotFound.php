<?php

namespace App\Exceptions\Api;

/** A 404: no such fan, or one who has been banned. */
class NotFound extends ApiFailed
{
    public function __construct()
    {
        parent::__construct('http_error', 404, 'Nobody here by that name.');
    }
}
