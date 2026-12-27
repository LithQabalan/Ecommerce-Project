<?php

namespace App\modules\Notifications\Models;

use App\modules\Users\Models\User;
use Illuminate\Database\Eloquent\Model;

class NotificationRecord extends Model
{
    protected $fillable = [
        'user_id',
        'title',
        'body',
        'data',
        'read_at',
    ];

    protected $casts = [
        'data' => 'array',
        'read_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
