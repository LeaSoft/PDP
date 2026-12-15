<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;


class Notification extends Model
{
    protected $fillable = [
        'user_id',
        'title',
        'message',
        'type',
        'read',
        'url',
        'read_at',
    ];

    protected $casts = ['read' => 'boolean', 'read_at' => 'datetime'];

    public function user() {
        return $this->belongsTo(User::class);
    }
}
