<?php

use App\Http\Controllers\EmbedController;
use App\Http\Controllers\EventFeedController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\MonitorController;
use App\Http\Controllers\ProfilePageController;
use App\Models\LegalText;
use App\Support\Csp\EmbedPolicy;
use Illuminate\Support\Facades\Route;
use Spatie\Csp\AddCspHeaders;

/*
| Öffentlicher Bereich
*/
Route::livewire('/', 'pages::calendar')->name('home');
Route::get('embed', EmbedController::class)->middleware(AddCspHeaders::class.':'.EmbedPolicy::class)->name('embed');
// öffentlich und ohne Anmeldung abrufbar (auch aus Einbettungen): begrenzen
Route::get('events.json', EventFeedController::class)->middleware('throttle:120,1')->name('events.feed');
Route::get('groups', [ProfilePageController::class, 'groups'])->name('groups.index');
Route::get('groups/{group}', [ProfilePageController::class, 'group'])->name('groups.show');
Route::get('locations', [ProfilePageController::class, 'locations'])->name('locations.index');
Route::get('locations/{location}', [ProfilePageController::class, 'location'])->name('locations.show');
Route::get('display/{monitor}', [MonitorController::class, 'show'])->name('monitors.show');
Route::get('display/{monitor}/data.json', [MonitorController::class, 'data'])->middleware('throttle:60,1')->name('monitors.data');
Route::get('{legal}', LegalPageController::class)
    ->whereIn('legal', array_column(LegalText::TYPES, 1))
    ->name('legal');

/*
| Admin-Backend
*/
Route::middleware('auth')->prefix('admin')->group(function () {
    Route::livewire('/', 'pages::admin.dashboard')->name('dashboard');
    Route::livewire('events', 'pages::admin.events')->name('admin.events');
    Route::livewire('embed', 'pages::admin.embed')->name('admin.embed');
    Route::livewire('monitors', 'pages::admin.monitors')->name('admin.monitors');
    Route::livewire('slides', 'pages::admin.slides')->name('admin.slides');
    Route::livewire('menus', 'pages::admin.menus')->name('admin.menus');

    // nur für Admins, alle anderen verwalten, was mit ihren OIDC-Gruppen verknüpft ist
    Route::middleware('can:admin')->group(function () {
        Route::livewire('groups', 'pages::admin.groups')->name('admin.groups');
        Route::livewire('locations', 'pages::admin.locations')->name('admin.locations');
        Route::livewire('tags', 'pages::admin.tags')->name('admin.tags');
        Route::livewire('legal', 'pages::admin.legal')->name('admin.legal');
        Route::livewire('canteens', 'pages::admin.canteens')->name('admin.canteens');
        Route::livewire('monitor-icons', 'pages::admin.monitor-icons')->name('admin.monitor-icons');
    });
});

require __DIR__.'/auth.php';
