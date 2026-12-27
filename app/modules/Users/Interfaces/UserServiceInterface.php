<?php

namespace App\Modules\Users\Interfaces;

use Illuminate\Http\Request;

interface UserServiceInterface
{
    public function isAdmin(int $userId): bool;
    public function getCurrentUserId(Request $request): ?int;
    public function getUserEmail(int $userId): ?string;
}
