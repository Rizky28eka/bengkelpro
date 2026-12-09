<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** @property ?Carbon $read_at */
class AppNotification extends Model
{
    use BelongsToOrganization;

    protected $table = 'app_notifications';

    protected $fillable = ['type', 'title', 'body', 'url'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
}
