<?php

namespace App\Actions;

use App\Models\User;
use App\Repositories\UserRepository;

class UpdateUserProfile
{
    public function __construct(private UserRepository $userRepository) {}

    /** @param array{name: string, email: string} $data */
    public function handle(User $user, array $data): void
    {
        $user->fill($data);
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }
        $this->userRepository->save($user);
    }
}
