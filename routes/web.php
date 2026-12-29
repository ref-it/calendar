<?php

use App\Http\Controllers\EmbedController;
use App\Http\Controllers\EventFeedController;
use App\Http\Controllers\EventPageController;
use App\Http\Controllers\IcalController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\MonitorController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\ProfilePageController;
use App\Http\Middleware\EnsureNewsletterEnabled;
use App\Models\LegalText;
use App\Support\Csp\EmbedPolicy;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use Spatie\Csp\AddCspHeaders;

/*
| Öffentlicher Bereich
*/
Route::livewire('/', 'pages::calendar')->name('home');
Route::get('embed', EmbedController::class)->middleware(AddCspHeaders::class.':'.EmbedPolicy::class)->name('embed');
// öffentlich und ohne Anmeldung abrufbar (auch aus Einbettungen): begrenzen
Route::get('events.json', EventFeedController::class)->middleware('throttle:120,1')->name('events.feed');
Route::get('events/{event}', EventPageController::class)->whereNumber('event')->name('events.show');
Route::middleware('throttle:60,1')->group(function () {
    Route::get('events/{event}.ics', [IcalController::class, 'event'])->whereNumber('event')->name('events.ical');
    Route::get('groups/{group}/calendar.ics', [IcalController::class, 'group'])->name('groups.ical');
    Route::get('locations/{location}/calendar.ics', [IcalController::class, 'location'])->name('locations.ical');
});
Route::get('groups', [ProfilePageController::class, 'groups'])->name('groups.index');
Route::get('groups/{group}', [ProfilePageController::class, 'group'])->name('groups.show');
Route::get('locations', [ProfilePageController::class, 'locations'])->name('locations.index');
Route::get('locations/{location}', [ProfilePageController::class, 'location'])->name('locations.show');
Route::get('display/{monitor}', [MonitorController::class, 'show'])->name('monitors.show');
Route::get('display/{monitor}/data.json', [MonitorController::class, 'data'])->middleware('throttle:60,1')->name('monitors.data');
Route::livewire('newsletter', 'pages::newsletter')->middleware(EnsureNewsletterEnabled::class)->name('newsletter');
Route::middleware('throttle:30,1')->group(function () {
    Route::get('newsletter/captcha.json', [NewsletterController::class, 'captcha'])->middleware(EnsureNewsletterEnabled::class)->name('newsletter.captcha');
    Route::get('newsletter/{subscriber}', [NewsletterController::class, 'show'])->name('newsletter.show');
    Route::post('newsletter/{subscriber}/confirm', [NewsletterController::class, 'confirm'])->name('newsletter.confirm');
    // auch direkt aus dem Mailprogramm (List-Unsubscribe-Post), daher ohne CSRF-Token
    Route::post('newsletter/{token}/unsubscribe', [NewsletterController::class, 'unsubscribe'])
        ->withoutMiddleware(PreventRequestForgery::class)
        ->name('newsletter.unsubscribe');
});
Route::get('{legal}', LegalPageController::class)
    ->whereIn('legal', LegalText::TYPES)
    ->name('legal');

/*
| Admin-Backend
*/
Route::middleware('auth')->prefix('admin')->group(function () {
    Route::livewire('/', 'pages::admin.dashboard')->name('dashboard');
    Route::livewire('events', 'pages::admin.events')->name('admin.events');
    Route::livewire('events/{event}', 'pages::admin.event')->whereNumber('event')->name('admin.events.edit');
    Route::livewire('embed', 'pages::admin.embed')->name('admin.embed');
    Route::livewire('monitors', 'pages::admin.monitors')->name('admin.monitors');
    Route::livewire('monitors/create', 'pages::admin.monitor')->name('admin.monitors.create');
    Route::livewire('monitors/{monitor}', 'pages::admin.monitor')->whereNumber('monitor')->name('admin.monitors.edit');
    Route::livewire('slides', 'pages::admin.slides')->name('admin.slides');
    Route::livewire('menus', 'pages::admin.menus')->name('admin.menus');
    Route::livewire('menus/create', 'pages::admin.menu')->name('admin.menus.create');
    Route::livewire('menus/{menu}', 'pages::admin.menu')->whereNumber('menu')->name('admin.menus.edit');

    // nur für Admins, alle anderen verwalten, was mit ihren OIDC-Gruppen verknüpft ist
    Route::middleware('can:admin')->group(function () {
        Route::livewire('groups', 'pages::admin.groups')->name('admin.groups');
        Route::livewire('groups/create', 'pages::admin.group')->name('admin.groups.create');
        Route::livewire('groups/{group}', 'pages::admin.group')->whereNumber('group')->name('admin.groups.edit');
        Route::livewire('locations', 'pages::admin.locations')->name('admin.locations');
        Route::livewire('tags', 'pages::admin.tags')->name('admin.tags');
        Route::livewire('newsletter', 'pages::admin.newsletter')->name('admin.newsletter');
        Route::livewire('legal', 'pages::admin.legal')->name('admin.legal');
        Route::livewire('canteens', 'pages::admin.canteens')->name('admin.canteens');
        Route::livewire('monitor-icons', 'pages::admin.monitor-icons')->name('admin.monitor-icons');
    });
});

require __DIR__.'/auth.php';
