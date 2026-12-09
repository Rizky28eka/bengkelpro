<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WarrantyClaim extends Model
{
    protected $fillable = ['warranty_id', 'claim_work_order_id', 'notes'];
}
