<?php

namespace App\DTO;

use Symfony\Component\Validator\Constraints as Assert;

class RefreshTokenRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Type('string', 'This value must be a string.')]
        #[Assert\Length(max: 128)]
        public readonly ?string $refresh_token,
    ) {}
}
