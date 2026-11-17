<?php

namespace App\DTO;

use Symfony\Component\Validator\Constraints as Assert;

class RegisterRequest
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Type('string', 'This value must be a string.')]
        #[Assert\Length(max: 72)]
        public readonly ?string $name,

        #[Assert\NotBlank]
        #[Assert\Email]
        #[Assert\Length(max: 255)]
        public readonly ?string $email,

        #[Assert\NotBlank]
        #[Assert\Type('string', 'This value must be a string.')]
        #[Assert\PasswordStrength]
        #[Assert\Length(max: 72)]
        public readonly ?string $password,
    ) {}
}
