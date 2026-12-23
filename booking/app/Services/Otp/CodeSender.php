<?php

namespace App\Services\Otp;

interface CodeSender
{
    public function send(string $phone, string $code): void;
}
