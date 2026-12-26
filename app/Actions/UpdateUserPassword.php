<?php

namespace App\Actions;

use App\Models\User;
use App\Repositories\UserRepository;

class UpdateUserPassword
{
    public function __construct(private UserRepository $userRepository) {}

    public function handle(User $user, string $password): void
    {
        $user->forceFill(['password' => $password]);
        $this->userRepository->save($user);
    }
}
