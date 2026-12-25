<?php

namespace App\Actions;

use App\Models\User;
use App\Repositories\UserRepository;

class DeleteUserProfile
{
    public function __construct(private UserRepository $users) {}

    public function handle(User $user): void
    {
        $this->users->delete($user);
    }
}
