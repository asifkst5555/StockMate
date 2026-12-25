<?php

use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PaypalPaymentController;
use App\Http\Controllers\PaystackPaymentController;
use App\Http\Controllers\RazorpayPaymentController;
use App\Http\Controllers\StripePaymentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

// Redirect root URL directly to POS login
Route::get('/', function () {
    return redirect('/login');
})->name('home');

// Root-level React SPA entry & catch-all routes
Route::any('/login', function () {
    return view('web.app');
})->name('app');

Route::any('/register', function () {
    return view('web.app');
});

Route::any('/forgot-password', function () {
    return view('web.app');
});

Route::any('/reset-password/{any?}', function () {
    return view('web.app');
})->where('any', '.*');

Route::any('/user/{any?}', function () {
    return view('web.app');
})->where('any', '.*');

Route::any('/admin/{any?}', function () {
    return view('web.app');
})->where('any', '.*');

// Backward-compatible redirect from legacy /app/* URLs
Route::any('/app', function () {
    return redirect('/login', 301);
});

Route::any('/app/{any}', function ($any) {
    return redirect('/' . ltrim($any, '/'), 301);
})->where('any', '.*');

Route::get('/email/verify/{id}', [AuthController::class, 'emailVerification'])
    ->middleware(['signed'])
    ->name('verification.verify');

Route::get('/email-verify', [AuthController::class, 'viewEmailVerification'])->name('email-verify');

Route::middleware(['set_language'])->group(function () {
    Route::get('/faqs', [HomeController::class, 'faqs'])->name('faqs');
    Route::get('/terms-and-conditions', [HomeController::class, 'termsAndConditions'])->name('terms-and-conditions');
    Route::get('/privacy-policy', [HomeController::class, 'privacyPolicy'])->name('privacy-policy');
    Route::get('/return-policy', [HomeController::class, 'returnPolicy'])->name('return-policy');
    Route::post('/', [HomeController::class, 'contactUs'])->name('contact-us');
});
Route::post('change-language', [HomeController::class, 'changeLanguage'])->name('change-language');

Route::any('/stripe/payment-success', [StripePaymentController::class, 'paymentSuccess'])->name('stripe-success');
Route::any('/stripe/failed/', [StripePaymentController::class, 'paymentFailed'])->name('stripe-failed');

Route::any('/paypal/paypal-success', [PaypalPaymentController::class, 'paymentSuccess'])->name('paypal-success');
Route::any('/paypal/failed/', [PaypalPaymentController::class, 'paymentFailed'])->name('paypal-failed');

Route::any('/razorpay/success', [RazorpayPaymentController::class, 'paymentSuccess'])->name('razorpay-success');
Route::any('/razorpay/failed/', [RazorpayPaymentController::class, 'paymentFailed'])->name('razorpay-failed');

Route::any('/paystack/payment-success', [PaystackPaymentController::class, 'paymentSuccess'])->name('paystack-success');

Route::post('/demo-quick-login', [AuthController::class, 'demoStoreAdminLogin'])
    ->middleware('throttle:10,1')
    ->name('demo.quick-login');

if (app()->environment('local')) {
    Route::post('/local-quick-login', [AuthController::class, 'quickLogin'])->name('local.quick-login');
}

// Unauthenticated web upgrade routes removed for P0 security (F-03); run `php artisan migrate` via CLI only.
