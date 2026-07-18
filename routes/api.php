<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AIChatController;
use App\Http\Middleware\ApiTokenMiddleware;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DormController;
use App\Http\Controllers\FacilityController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\MaintenanceRequestController;
use App\Http\Controllers\MaintenanceStaffController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ResidentController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\RoomAvailabilityController;
use App\Http\Controllers\RoomFacilityController;
use App\Http\Controllers\PasswordResetController;

/*
|--------------------------------------------------------------------------
| Public Authentication Routes
|--------------------------------------------------------------------------
*/

Route::post('/residents', [ResidentController::class, 'store']);
Route::post('/residents/login', [ResidentController::class, 'login']);
Route::post('/residents/logout', [ResidentController::class, 'logout']);

Route::post('/admins/login', [AdminController::class, 'login']);
Route::post('/admins/logout', [AdminController::class, 'logout']);

Route::post('/maintenance-staff/login', [MaintenanceStaffController::class, 'login']);
Route::post('/maintenance-staff/logout', [MaintenanceStaffController::class, 'logout']);

Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink']);
Route::post('/reset-password', [PasswordResetController::class, 'resetPassword']);

Route::get('/verify-email', [ResidentController::class, 'verifyEmail']);
Route::post('/residents/resend-verification', [ResidentController::class, 'resendVerification']);

/*
|--------------------------------------------------------------------------
| Public Browsing Routes
|--------------------------------------------------------------------------
*/

Route::get('/dorms', [DormController::class, 'index']);
Route::get('/dorms/{id}', [DormController::class, 'show']);

Route::get('/rooms', [RoomController::class, 'index']);
Route::get('/rooms/{id}', [RoomController::class, 'show']);

Route::get('/reviews', [ReviewController::class, 'index']);
Route::get('/reviews/{id}', [ReviewController::class, 'show']);

Route::get('/images', [ImageController::class, 'index']);
Route::get('/images/{id}', [ImageController::class, 'show']);

Route::get('/facilities', [FacilityController::class, 'index']);
Route::get('/facilities/{id}', [FacilityController::class, 'show']);

Route::get('/room-availabilities', [RoomAvailabilityController::class, 'index']);
Route::get('/room-availabilities/{id}', [RoomAvailabilityController::class, 'show']);

Route::get('/room-facilities', [RoomFacilityController::class, 'index']);
Route::get('/room-facilities/{room_id}/{facility_id}', [RoomFacilityController::class, 'show']);

/*
|--------------------------------------------------------------------------
| Resident Profile Routes
|--------------------------------------------------------------------------
| Admin can update any resident.
| Resident can update profile from ProfilePage.
|--------------------------------------------------------------------------
*/

Route::middleware([ApiTokenMiddleware::class . ':admin,resident'])->group(function () {
    Route::get('/residents/{id}', [ResidentController::class, 'show']);
    Route::put('/residents/{id}', [ResidentController::class, 'update']);
});

/*
|--------------------------------------------------------------------------
| Admin Protected Routes
|--------------------------------------------------------------------------
*/

Route::middleware([ApiTokenMiddleware::class . ':admin'])->group(function () {
    Route::get('/admins', [AdminController::class, 'index']);
    Route::get('/admins/{id}', [AdminController::class, 'show']);
    Route::post('/admins', [AdminController::class, 'store']);
    Route::put('/admins/{id}', [AdminController::class, 'update']);
    Route::delete('/admins/{id}', [AdminController::class, 'destroy']);

    Route::post('/dorms', [DormController::class, 'store']);
    Route::put('/dorms/{id}', [DormController::class, 'update']);
    Route::delete('/dorms/{id}', [DormController::class, 'destroy']);

    Route::post('/rooms', [RoomController::class, 'store']);
    Route::put('/rooms/{id}', [RoomController::class, 'update']);
    Route::delete('/rooms/{id}', [RoomController::class, 'destroy']);

    Route::get('/residents', [ResidentController::class, 'index']);
    Route::delete('/residents/{id}', [ResidentController::class, 'destroy']);

    Route::get('/maintenance-staff', [MaintenanceStaffController::class, 'index']);
    Route::get('/maintenance-staff/{id}', [MaintenanceStaffController::class, 'show']);
    Route::post('/maintenance-staff', [MaintenanceStaffController::class, 'store']);
    Route::put('/maintenance-staff/{id}', [MaintenanceStaffController::class, 'update']);
    Route::delete('/maintenance-staff/{id}', [MaintenanceStaffController::class, 'destroy']);

    Route::post('/facilities', [FacilityController::class, 'store']);
    Route::put('/facilities/{id}', [FacilityController::class, 'update']);
    Route::delete('/facilities/{id}', [FacilityController::class, 'destroy']);

    Route::post('/images', [ImageController::class, 'store']);
    Route::put('/images/{id}', [ImageController::class, 'update']);
    Route::delete('/images/{id}', [ImageController::class, 'destroy']);

    Route::post('/room-availabilities', [RoomAvailabilityController::class, 'store']);
    Route::put('/room-availabilities/{id}', [RoomAvailabilityController::class, 'update']);
    Route::delete('/room-availabilities/{id}', [RoomAvailabilityController::class, 'destroy']);

    Route::post('/room-facilities', [RoomFacilityController::class, 'store']);
    Route::delete('/room-facilities/{room_id}/{facility_id}', [RoomFacilityController::class, 'destroy']);
});

/*
|--------------------------------------------------------------------------
| Booking Routes
|--------------------------------------------------------------------------
*/

Route::middleware([ApiTokenMiddleware::class . ':admin,resident'])->group(function () {
    Route::get('/bookings', [BookingController::class, 'index']);
    Route::get('/bookings/{id}', [BookingController::class, 'show']);
    Route::post('/bookings', [BookingController::class, 'store']);
    Route::put('/bookings/{id}', [BookingController::class, 'update']);
    Route::delete('/bookings/{id}', [BookingController::class, 'destroy']);
    Route::post('/bookings/check-availability', [BookingController::class, 'checkAvailability']);
    Route::get('/rooms/{roomId}/unavailable-ranges', [BookingController::class, 'getRoomUnavailableRanges']);
});

/*
|--------------------------------------------------------------------------
| Payment Routes
|--------------------------------------------------------------------------
*/

Route::middleware([ApiTokenMiddleware::class . ':admin,resident'])->group(function () {
    Route::get('/payments', [PaymentController::class, 'index']);
    Route::post('/payments/create-checkout-session', [PaymentController::class, 'createStripeCheckoutSession']);
    Route::post('/payments/confirm-stripe-payment', [PaymentController::class, 'confirmStripePayment']);
    Route::get('/payments/{id}', [PaymentController::class, 'show']);
    Route::post('/payments', [PaymentController::class, 'store']);
    Route::put('/payments/{id}', [PaymentController::class, 'update']);
    Route::delete('/payments/{id}', [PaymentController::class, 'destroy']);
});

/*
|--------------------------------------------------------------------------
| Document Routes
|--------------------------------------------------------------------------
*/

Route::middleware([ApiTokenMiddleware::class . ':admin,resident'])->group(function () {
    Route::get('/documents', [DocumentController::class, 'index']);
    Route::get('/documents/{id}', [DocumentController::class, 'show']);
    Route::post('/documents', [DocumentController::class, 'store']);
    Route::put('/documents/{id}', [DocumentController::class, 'update']);
    Route::delete('/documents/{id}', [DocumentController::class, 'destroy']);
});

/*
|--------------------------------------------------------------------------
| Maintenance Request Routes
|--------------------------------------------------------------------------
*/

Route::middleware([ApiTokenMiddleware::class . ':admin,resident,maintenance_staff'])->group(function () {
    Route::get('/maintenance-requests', [MaintenanceRequestController::class, 'index']);
    Route::put('/maintenance-requests/{id}/claim', [MaintenanceRequestController::class, 'claim']);
    Route::put('/maintenance-requests/{id}/complete', [MaintenanceRequestController::class, 'completeAssigned']);
    Route::get('/maintenance-requests/{id}', [MaintenanceRequestController::class, 'show']);
    Route::post('/maintenance-requests', [MaintenanceRequestController::class, 'store']);
    Route::put('/maintenance-requests/{id}', [MaintenanceRequestController::class, 'update']);
    Route::delete('/maintenance-requests/{id}', [MaintenanceRequestController::class, 'destroy']);
});

/*
|--------------------------------------------------------------------------
| Review Protected Routes
|--------------------------------------------------------------------------
*/

Route::middleware([ApiTokenMiddleware::class . ':admin,resident'])->group(function () {
    Route::post('/reviews', [ReviewController::class, 'store']);
    Route::put('/reviews/{id}', [ReviewController::class, 'update']);
    Route::delete('/reviews/{id}', [ReviewController::class, 'destroy']);
});

/*
|--------------------------------------------------------------------------
| Notification Routes
|--------------------------------------------------------------------------
*/

Route::middleware([ApiTokenMiddleware::class . ':admin,resident,maintenance_staff'])->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/{id}', [NotificationController::class, 'show']);
    Route::post('/notifications', [NotificationController::class, 'store']);
    Route::put('/notifications/{id}', [NotificationController::class, 'update']);
    Route::delete('/notifications/{id}', [NotificationController::class, 'destroy']);
});

Route::post('/ai-chat', [AIChatController::class, 'chat']);