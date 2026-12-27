<?php

namespace App\Modules\Orders\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Modules\Orders\Models\OrderItem;

class Order extends Model
{
    protected $fillable = [
        'user_id',
        'status',
        'total_amount',
        'shipping_address',
    ];

    protected $casts = [
        'shipping_address' => 'array',
        'total_amount' => 'decimal:2',
    ];

    public function items(): HasMany
    {
        // تم تصحيح الخطأ هنا من OrderI إلى OrderItem
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    // دوال مساعدة لتغيير حالة الطلب (Domain Logic)
    public function markAsPaid(): void
    {
        $this->update(['status' => 'paid']);
    }

    public function cancel(): void
    {
        $this->update(['status' => 'cancelled']);
    }
}
