<?php

use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\EstimateController;
use App\Http\Controllers\Api\FileController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\InspectionController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PurchasingController;
use App\Http\Controllers\Api\ReminderController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\VehicleController;
use App\Http\Controllers\Api\WarrantyController;
use App\Http\Controllers\Api\WhatsAppWebhookController;
use App\Http\Controllers\Api\WorkOrderController;
use App\Http\Middleware\BlockInDemo;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->whereNumber(['user', 'customer', 'vehicle', 'workOrder', 'item', 'payment', 'catalogItem', 'reminder'])->group(function () {
    // publik: hanya pemegang tautan bertoken; tanpa data pribadi pelanggan
    Route::prefix('public')->middleware('throttle:30,1')->group(function () {
        Route::get('estimates/{token}', [EstimateController::class, 'publicShow'])->where('token', '[A-Za-z0-9]{64}');
        Route::post('estimates/{token}', [EstimateController::class, 'publicRespond'])->where('token', '[A-Za-z0-9]{64}');
    });

    Route::get('health', [HealthController::class, 'show'])->middleware('throttle:60,1');

    // webhook penyedia pesan: keabsahan dari tanda tangan HMAC, bukan dari sesi
    Route::get('webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->middleware('throttle:60,1');
    Route::post('webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])->middleware('throttle:300,1');

    // berkas privat: hanya lewat tautan bertanda tangan berumur pendek
    Route::get('files/{path}', [FileController::class, 'show'])->where('path', '.*')->middleware(['signed', 'throttle:120,1'])->name('files.show');

    Route::prefix('auth')->group(function () {
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1')->middleware(BlockInDemo::class);
        Route::post('login', [AuthController::class, 'login']);
        Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1')->middleware(BlockInDemo::class);
        Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1')->middleware(BlockInDemo::class);

        // hanya token pembaruan
        Route::post('refresh', [AuthController::class, 'refresh'])->middleware(['auth:sanctum', 'ability:refresh']);
    });

    // hanya token akses
    Route::middleware(['auth:sanctum', 'ability:access', 'active'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::post('auth/change-password', [AuthController::class, 'changePassword'])->middleware(BlockInDemo::class);

        Route::get('health/details', [HealthController::class, 'details']);
        Route::get('search', [SearchController::class, 'index'])->middleware('throttle:120,1');
        Route::get('messages', [MessageController::class, 'index']);
        Route::post('messages', [MessageController::class, 'store']);
        Route::post('messages/{message}/simulate', [MessageController::class, 'simulate'])->whereNumber('message');
        Route::get('emails', [MessageController::class, 'emails']);
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
        Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->whereNumber('notification');
        Route::get('notification-preferences', [NotificationController::class, 'preferences']);
        Route::put('notification-preferences', [NotificationController::class, 'updatePreferences']);
        Route::get('users', [UserController::class, 'index']);
        Route::get('dashboard', [DashboardController::class, 'show']);
        Route::get('work-orders/{workOrder}/estimates', [EstimateController::class, 'show']);
        Route::post('work-orders/{workOrder}/estimates', [EstimateController::class, 'store']);
        Route::get('work-orders/{workOrder}/inspection', [InspectionController::class, 'show']);
        Route::put('work-orders/{workOrder}/inspection', [InspectionController::class, 'save']);
        Route::post('work-orders/{workOrder}/inspection/items/{item}/photo', [InspectionController::class, 'photo'])->whereNumber('item');
        Route::post('work-orders/{workOrder}/inspection/sign', [InspectionController::class, 'sign']);
        Route::get('vehicles/{vehicle}/warranties', [WarrantyController::class, 'index']);
        Route::post('warranties/{warranty}/claim', [WarrantyController::class, 'claim'])->whereNumber('warranty');
        Route::get('suppliers', [PurchasingController::class, 'suppliers']);
        Route::post('suppliers', [PurchasingController::class, 'storeSupplier']);
        Route::get('purchase-orders', [PurchasingController::class, 'index']);
        Route::post('purchase-orders', [PurchasingController::class, 'store']);
        Route::post('purchase-orders/{purchaseOrder}/order', [PurchasingController::class, 'order'])->whereNumber('purchaseOrder');
        Route::post('purchase-orders/{purchaseOrder}/receive', [PurchasingController::class, 'receive'])->whereNumber('purchaseOrder');
        Route::post('purchase-orders/{purchaseOrder}/cancel', [PurchasingController::class, 'cancel'])->whereNumber('purchaseOrder');
        Route::get('customer-accounts', [UserController::class, 'customerAccounts']);
        Route::get('mechanics', [UserController::class, 'mechanics']);
        Route::post('users', [UserController::class, 'store'])->middleware(BlockInDemo::class);
        Route::patch('users/{user}/role', [UserController::class, 'updateRole'])->middleware(BlockInDemo::class);
        Route::post('users/{user}/revoke', [UserController::class, 'revoke'])->middleware(BlockInDemo::class);
        Route::get('audit-logs', [AuditLogController::class, 'index']);

        Route::get('customers', [CustomerController::class, 'index']);
        Route::post('customers', [CustomerController::class, 'store']);
        Route::get('customers/{customer}', [CustomerController::class, 'show']);
        Route::patch('customers/{customer}', [CustomerController::class, 'update']);
        Route::post('customers/{customer}/link-user', [CustomerController::class, 'linkUser']);

        Route::get('vehicles', [VehicleController::class, 'index']);
        Route::post('vehicles', [VehicleController::class, 'store']);
        Route::get('vehicles/{vehicle}', [VehicleController::class, 'show']);
        Route::patch('vehicles/{vehicle}', [VehicleController::class, 'update']);
        Route::get('vehicles/{vehicle}/history', [VehicleController::class, 'history']);

        Route::get('work-orders', [WorkOrderController::class, 'index']);
        Route::post('work-orders', [WorkOrderController::class, 'store']);
        Route::get('work-orders/{workOrder}', [WorkOrderController::class, 'show']);
        Route::delete('work-orders/{workOrder}', [WorkOrderController::class, 'destroy']);
        Route::post('work-orders/{workOrder}/assign', [WorkOrderController::class, 'assign']);
        Route::post('work-orders/{workOrder}/status', [WorkOrderController::class, 'status']);
        Route::post('work-orders/{workOrder}/items', [WorkOrderController::class, 'addItem']);
        Route::delete('work-orders/{workOrder}/items/{item}', [WorkOrderController::class, 'removeItem']);
        Route::get('work-orders/{workOrder}/invoice', [WorkOrderController::class, 'invoice']);
        Route::post('work-orders/{workOrder}/payments', [PaymentController::class, 'store']);
        Route::post('payments/{payment}/void', [PaymentController::class, 'void']);

        Route::get('catalog', [CatalogController::class, 'index']);
        Route::post('catalog', [CatalogController::class, 'store']);
        Route::patch('catalog/{catalogItem}', [CatalogController::class, 'update']);
        Route::post('catalog/{catalogItem}/stock', [CatalogController::class, 'adjustStock']);

        Route::get('reminders', [ReminderController::class, 'index']);
        Route::post('reminders', [ReminderController::class, 'store']);
        Route::post('reminders/{reminder}/done', [ReminderController::class, 'done']);
        Route::post('reminders/{reminder}/send', [ReminderController::class, 'send'])->middleware('throttle:30,1');

        Route::get('reports/daily', [ReportController::class, 'daily']);
        Route::get('reports/daily.csv', [ReportController::class, 'dailyCsv']);
    });
});
