<?php

namespace App\modules\Notifications\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class NotificationController extends Controller  
{
    /**
     * جلب إشعارات المستخدم مع الترقيم الصفحات (Pagination)
     */
    public function index(Request $request)
    {
        $notifications = $request->user()
            ->notificationsRecords()
            ->latest() // مرتبة من الأحدث إلى الأقدم
            ->paginate(15);

        return response()->json([
            'status' => true,
            'data'   => $notifications
        ]);
    }

    /**
     * تحديد إشعار معين كمقروء (mark as read)
     */
    public function markAsRead(Request $request, $id)
    {
        $notification = $request->user()
            ->notificationsRecords()
            ->where('id', $id)
            ->firstOrFail();

        $notification->update([
            'read_at' => now()
        ]);

        return response()->json([
            'status'  => true,
            'message' => 'تم تعليم الإشعار كمقروء'
        ]);
    }

    /**
     * تحديد كافة إشعارات المستخدم كمقروءة
     */
    public function markAllAsRead(Request $request)
    {
        $request->user()
            ->notificationsRecords()
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'status'  => true,
            'message' => 'تم تعليم جميع الإشعارات كمقروءة'
        ]);
    }
}
