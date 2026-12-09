<?php

namespace App\Events;

use App\Models\WorkOrder;
use Illuminate\Foundation\Events\Dispatchable;

class WorkOrderCompleted
{
    use Dispatchable;

    public function __construct(public WorkOrder $order) {}
}
