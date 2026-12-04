<?php

namespace App\DTOs\Auth;

class ResetPasswordDTO
{
    public function __construct(
        public readonly string $mail,
        #[\SensitiveParameter]
        public readonly string $token,
        #[\SensitiveParameter]
        public readonly string $password,
    ) {}
}
