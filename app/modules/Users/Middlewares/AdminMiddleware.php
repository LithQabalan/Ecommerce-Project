<?php

namespace App\Modules\Users\Middlewares;

use App\Modules\Users\Interfaces\UserServiceInterface;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminMiddleware
{
    protected  UserServiceInterface $userService;
    public function __construct(UserServiceInterface $userService)
    {
        $this->userService = $userService;
    }
   
    public function handle(Request $request, Closure $next): Response
    {
        $userId = $this->userService->getCurrentUserId($request);

        // التحقق مما إذا كان مشرفاً
        if (!$this->userService->isAdmin($userId)) {
            abort(403, 'غير مصرح لك بالقيام بهذه العملية، هذه الصلاحية للمسؤولين.');
        }
        return $next($request);
    }
}
