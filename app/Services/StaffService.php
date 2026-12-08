<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class StaffService
{
    public const PER_PAGE = 30;

    public function paginate(int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        return User::query()
            ->select(['id', 'name', 'email', 'role', 'is_active'])
            ->latest('id')
            ->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): User
    {
        $user = new User($data);
        $user->role = UserRole::Employee;
        $user->is_active = true;
        $user->save();

        return $user;
    }

    public function deactivate(User $user): User
    {
        $user->is_active = false;
        $user->save();

        return $user;
    }
}
