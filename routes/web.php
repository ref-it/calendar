<?php

use App\Http\Controllers\EmbedController;
use App\Http\Controllers\EventFeedController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\ProfilePageController;
use App\Models\LegalText;
use Illuminate\Support\Facades\Route;

/*
| Öffentlicher Bereich
*/
Route::livewire('/', 'pages::calendar')->name('home');
Route::get('embed', EmbedController::class)->middleware('csp:embed')->name('embed');
// öffentlich und ohne Anmeldung abrufbar (auch aus Einbettungen): begrenzen
Route::get('events.json', EventFeedController::class)->middleware('throttle:120,1')->name('events.feed');
Route::get('groups', [ProfilePageController::class, 'groups'])->name('groups.index');
Route::get('groups/{group}', [ProfilePageController::class, 'group'])->name('groups.show');
Route::get('locations', [ProfilePageController::class, 'locations'])->name('locations.index');
Route::get('locations/{location}', [ProfilePageController::class, 'location'])->name('locations.show');
Route::get('{legal}', LegalPageController::class)
    ->whereIn('legal', array_column(LegalText::TYPES, 1))
    ->name('legal');

/*
| Admin-Backend
*/
Route::middleware('auth')->prefix('admin')->group(function () {
    Route::livewire('/', 'pages::admin.dashboard')->name('dashboard');
    Route::livewire('groups', 'pages::admin.groups')->name('admin.groups');
    Route::livewire('locations', 'pages::admin.locations')->name('admin.locations');
    Route::livewire('events', 'pages::admin.events')->name('admin.events');
    Route::livewire('tags', 'pages::admin.tags')->name('admin.tags');
    Route::livewire('embed', 'pages::admin.embed')->name('admin.embed');
    Route::livewire('legal', 'pages::admin.legal')->name('admin.legal');
});

require __DIR__.'/auth.php';
