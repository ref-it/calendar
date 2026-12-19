<?php

use App\Http\Controllers\Auth\BackchannelLogoutController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\OidcController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [OidcController::class, 'redirect'])->name('login');
    Route::get('auth/oidc/callback', [OidcController::class, 'callback'])->name('oidc.callback');
});

Route::post('logout', LogoutController::class)->middleware('auth')->name('logout');
Route::get('auth/oidc/logged-out', [LogoutController::class, 'loggedOut'])->name('oidc.logged-out');

// Vom Identity Provider aufgerufen (Server zu Server): ohne Sitzung und CSRF-Token
Route::post('auth/oidc/backchannel-logout', BackchannelLogoutController::class)
    ->withoutMiddleware('web')
    ->middleware('throttle:30,1')
    ->name('oidc.backchannel-logout');
