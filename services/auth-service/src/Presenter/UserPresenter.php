<?php

namespace App\Presenter;

use App\Entity\User;

class UserPresenter
{
    public function present(User $user): array
    {
        return [
            'id' => $user->getId(),
            'name' => $user->getName(),
            'email' => $user->getEmail(),
        ];
    }
}
