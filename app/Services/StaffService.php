<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StaffService
{
    public const PER_PAGE = 30;

    public function paginate(bool $deleted = false, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        return User::query()
            ->select(['id', 'name', 'email', 'photo_path', 'role', 'is_active'])
            ->when($deleted, fn (Builder $query) => $query->onlyTrashed()->addSelect('deleted_at'))
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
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

    /**
     * Lets a deactivated employee sign in again.
     */
    public function activate(User $user): User
    {
        $user->is_active = true;
        $user->save();

        return $user;
    }

    /**
     * Soft deletes the employee, keeping who deleted them: they can no longer sign in,
     * and their name stays on the records they made.
     */
    public function delete(User $user, int $userId): void
    {
        DB::transaction(function () use ($user, $userId): void {
            $user->deleted_by = $userId;
            // A remember-me cookie from before the delete must not work again after a restore.
            $user->setRememberToken(Str::random(60));
            $user->save();
            $user->delete();
        });
    }

    public function restore(User $user): void
    {
        $user->deleted_by = null;
        $user->restore();
    }
}
