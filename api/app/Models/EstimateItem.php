<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EstimateItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['catalog_item_id', 'type', 'name', 'quantity', 'unit_price', 'approval_status'];
}
