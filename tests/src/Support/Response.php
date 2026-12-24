<?php

namespace Uploady\Tests\Support;

final class Response
{
    /**
     * @param string $location The page of the redirect, for example login.php
     */
    public function __construct(
        public readonly int $status,
        public readonly string $location,
        public readonly string $body
    ) {
    }

    public function json(string $key): mixed
    {
        return json_decode($this->body, true)[$key] ?? null;
    }
}
