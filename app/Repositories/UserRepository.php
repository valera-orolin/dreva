<?php

namespace App\Repositories;

use App\Models\User;

class UserRepository
{
    public function emailExists(string $email, ?int $exceptId): bool
    {
        return User::query()->where('email', $email)
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))->exists();
    }

    /** @param array{name: string, email: string, password: string} $data */
    public function create(array $data): User
    {
        return User::query()->create($data);
    }

    public function save(User $user): void
    {
        $user->save();
    }

    public function delete(User $user): void
    {
        $user->delete();
    }
}
