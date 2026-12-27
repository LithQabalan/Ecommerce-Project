<?php

use App\Modules\Orders\Models\Order;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});
Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// قناة طلبات الزبون الخاصة داخل موديول الأوردز
Broadcast::channel('order.{orderId}', function ($user, $orderId) {
    // 1. ابحث عن الطلب في قاعدة البيانات
    $order = Order::find($orderId);

    // 2. إذا الطلب غير موجود، ارفض الوصول فوراً
    if (!$order) {
        return false;
    }

    // 3. قارن بين صاحب الطلب (user_id المخزن بالطلب) وبين المستخدم الحالي (المتصل بالـ Token)
    // أو إذا كان المستخدم الحالي مسؤلاً (Admin) بنسمح له يشوف أي طلب
    return (int) $order->user_id === (int) $user->id || $user->role === 'admin';
});

// قناة لوحة تحكم المسؤولين (للأدمن حصراً)
Broadcast::channel('admin.dashboard', function ($user) {
    return $user->role === 'admin'; 
});