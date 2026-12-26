<?php

namespace App\Actions;

use App\Models\User;
use App\Repositories\UserRepository;

class DeleteUserProfile
{
    public function __construct(private UserRepository $userRepository) {}

    public function handle(User $user): void
    {
        $this->userRepository->delete($user);
    }
}
