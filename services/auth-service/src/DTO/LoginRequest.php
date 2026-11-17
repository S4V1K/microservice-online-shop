<?php

namespace App\DTO;

use Symfony\Component\Validator\Constraints as Assert;

class LoginRequest
{
    public function __construct(

        #[Assert\NotBlank]
        #[Assert\Email]
        #[Assert\Type('string', 'This value must be a string.')]
        #[Assert\Length(max: 255)]
        public readonly ?string $email,

        #[Assert\NotBlank]
        #[Assert\Length(max: 72)]
        public readonly ?string $password,
    ) {}
}
