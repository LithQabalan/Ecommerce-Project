<?php

namespace App\Modules\Users\Services;

use App\Modules\Users\Interfaces\UserServiceInterface;
use App\Modules\Users\Models\User;
use Illuminate\Http\Request;
use Override;

class UserService implements UserServiceInterface
{
    public function isAdmin(int $userId): bool
    {
        $userId = is_object($userId) ? $userId->id : (int) $userId;

        $user = User::find($userId);

        return $user && $user->role === 'admin';
    }

    public function getCurrentUserId(Request $request): ?int
    {
        $user = $request->user();

        return $user ? $user->id : null;
    }
    #[Override]
    public function getUserEmail(int $userId): ?string
    {
        $user = User::find($userId);

        return $user ? $user->email : null;
    }
}