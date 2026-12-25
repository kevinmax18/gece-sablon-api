<?php

use App\Http\Controllers\AdminAccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryColorController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CategorySizeController;
use App\Http\Controllers\DeviceTokenController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PrintSizeController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\WelcomeSlideController;
use App\Http\Controllers\WorkshopContactController;
use Illuminate\Support\Facades\Route;

// ---- Publik (tamu boleh melihat katalog) ----
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth-register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
Route::post('/email/verify', [AuthController::class, 'verifyEmail'])->middleware('throttle:otp-verify');
Route::post('/email/resend', [AuthController::class, 'resendEmailVerification'])->middleware('throttle:otp-resend');
Route::post('/password/forgot', [AuthController::class, 'forgotPassword'])->middleware('throttle:otp-forgot');
Route::post('/password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:otp-reset');
Route::middleware('throttle:api-public')->group(function () {
    Route::get('/products', [ProductController::class, 'index']);
    Route::get('/products/{product}', [ProductController::class, 'show']);
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::get('/categories/{category}', [CategoryController::class, 'show']);
    Route::get('/workshop-contact', [WorkshopContactController::class, 'show']);
    Route::get('/welcome-slides', [WelcomeSlideController::class, 'index']);
});

// ---- Wajib login ----
Route::middleware(['auth:sanctum', 'throttle:api-auth'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::delete('/me', [AuthController::class, 'destroyMe'])->middleware('role:customer');
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::post('/profile/avatar', [ProfileController::class, 'uploadAvatar']);
    Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar']);
    Route::post('/password/change', [AuthController::class, 'changePassword']);

    // Sesi perangkat (semua peran yang login)
    Route::get('/sessions', [SessionController::class, 'index']);
    Route::delete('/sessions/{id}', [SessionController::class, 'destroy'])->whereNumber('id');
    Route::delete('/sessions', [SessionController::class, 'destroyOthers']);

    // Notifikasi dalam aplikasi
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);

    // Token perangkat push FCM
    Route::post('/device-tokens', [DeviceTokenController::class, 'store']);
    Route::delete('/device-tokens', [DeviceTokenController::class, 'destroy']);

    // Ukuran sablon aktif (semua peran yang login)
    Route::get('/print-sizes', [PrintSizeController::class, 'index']);

    // Pesanan (pelanggan: miliknya; admin/owner: semua)
    Route::get('/orders', [OrderController::class, 'index']);
    Route::post('/orders', [OrderController::class, 'store']);
    Route::get('/orders/{order}', [OrderController::class, 'show']);
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel']);

    // ---- Admin dan Owner ----
    Route::middleware('role:admin,owner')->group(function () {
        Route::post('/staff/orders', [OrderController::class, 'store']);
        Route::put('/orders/{order}/status', [OrderController::class, 'updateStatus']);
        Route::put('/orders/{order}/production', [OrderController::class, 'updateProduction']);

        Route::get('/stock', [StockController::class, 'index']);
        Route::post('/stock', [StockController::class, 'store']);
        Route::put('/stock/{id}', [StockController::class, 'update']);
        Route::delete('/stock/{id}', [StockController::class, 'destroy']);

        Route::put('/staff/workshop-contact', [WorkshopContactController::class, 'update']);

        Route::get('/staff/welcome-slides', [WelcomeSlideController::class, 'staffIndex']);
        Route::post('/staff/welcome-slides', [WelcomeSlideController::class, 'store']);
        Route::put('/staff/welcome-slides/reorder', [WelcomeSlideController::class, 'reorder']);
        Route::put('/staff/welcome-slides/{welcomeSlide}', [WelcomeSlideController::class, 'update']);
        Route::delete('/staff/welcome-slides/{welcomeSlide}', [WelcomeSlideController::class, 'destroy']);

        Route::get('/staff/products', [ProductController::class, 'ownerIndex']);
        Route::post('/staff/products', [ProductController::class, 'store']);
        Route::put('/staff/products/{product}', [ProductController::class, 'update']);
        Route::post('/staff/products/{product}/image', [ProductController::class, 'uploadImage']);
        Route::delete('/staff/products/{product}/image', [ProductController::class, 'destroyImage']);
    });

    // ---- Owner saja (keuangan, hapus produk, kategori, akun admin) ----
    Route::middleware('role:owner')->group(function () {
        // TODO: hapus alias /owner/products setelah Android diperbarui
        Route::get('/owner/products', [ProductController::class, 'ownerIndex']);
        Route::post('/owner/products', [ProductController::class, 'store']);
        Route::put('/owner/products/{product}', [ProductController::class, 'update']);
        Route::delete('/owner/products/{product}', [ProductController::class, 'destroy']);
        Route::post('/products', [ProductController::class, 'store']);
        Route::put('/products/{product}', [ProductController::class, 'update']);
        Route::delete('/products/{product}', [ProductController::class, 'destroy']);
        Route::post('/owner/products/{product}/image', [ProductController::class, 'uploadImage']);
        Route::delete('/owner/products/{product}/image', [ProductController::class, 'destroyImage']);

        Route::post('/owner/categories', [CategoryController::class, 'store']);
        Route::put('/owner/categories/{category}', [CategoryController::class, 'update']);
        Route::delete('/owner/categories/{category}', [CategoryController::class, 'destroy']);

        Route::post('/owner/categories/{category}/colors', [CategoryColorController::class, 'store']);
        Route::put('/owner/categories/{category}/colors/{color}', [CategoryColorController::class, 'update']);
        Route::delete('/owner/categories/{category}/colors/{color}', [CategoryColorController::class, 'destroy']);

        Route::post('/owner/categories/{category}/sizes', [CategorySizeController::class, 'store']);
        Route::put('/owner/categories/{category}/sizes/{size}', [CategorySizeController::class, 'update']);
        Route::delete('/owner/categories/{category}/sizes/{size}', [CategorySizeController::class, 'destroy']);

        Route::get('/finance/summary', [TransactionController::class, 'summary']);
        Route::get('/finance/transactions', [TransactionController::class, 'index']);
        Route::post('/finance/transactions', [TransactionController::class, 'store']);
        Route::put('/finance/transactions/{id}', [TransactionController::class, 'update']);
        Route::delete('/finance/transactions/{id}', [TransactionController::class, 'destroy']);

        Route::get('/owner/print-sizes', [PrintSizeController::class, 'ownerIndex']);
        Route::post('/owner/print-sizes', [PrintSizeController::class, 'store']);
        Route::put('/owner/print-sizes/reorder', [PrintSizeController::class, 'reorder']);
        Route::put('/owner/print-sizes/{printSize}', [PrintSizeController::class, 'update']);
        Route::delete('/owner/print-sizes/{printSize}', [PrintSizeController::class, 'destroy']);

        Route::get('/owner/admins', [AdminAccountController::class, 'index']);
        Route::post('/owner/admins', [AdminAccountController::class, 'store']);
        Route::put('/owner/admins/{id}', [AdminAccountController::class, 'update']);
        Route::delete('/owner/admins/{id}', [AdminAccountController::class, 'destroy']);
    });
});
