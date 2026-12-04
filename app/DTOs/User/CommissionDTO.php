<?php

namespace App\DTOs\User;

// Une commission saisie par l'admin (KAN-114) : `id` de la commission renommée, null à l'ajout
class CommissionDTO
{
    public function __construct(
        public readonly ?int $id,
        public readonly string $name,
    ) {}
}
