<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    use BelongsToOrganization;

    public const RANK = ['sent' => 1, 'delivered' => 2, 'read' => 3];

    protected $fillable = ['direction', 'channel', 'phone', 'body', 'idempotency_key', 'status', 'provider_id', 'error'];
}
