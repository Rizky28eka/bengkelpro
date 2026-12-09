<?php

use App\Broadcasting\MechanicOrdersChannel;
use App\Broadcasting\OrganizationOrdersChannel;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('organization.{organizationId}.orders', OrganizationOrdersChannel::class);
Broadcast::channel('mechanic.{userId}.orders', MechanicOrdersChannel::class);
