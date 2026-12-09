<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class SandboxEmail extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['to', 'subject', 'body'];
}
