<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationPreference extends Model
{
    protected $fillable = ['user_id', 'type', 'in_app', 'push', 'email'];

    protected function casts(): array
    {
        return ['in_app' => 'bool', 'push' => 'bool', 'email' => 'bool'];
    }
}
