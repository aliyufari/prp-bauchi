<?php

use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Dashboard\PortalController;
use App\Http\Controllers\PublicSiteController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Public
|--------------------------------------------------------------------------
*/
Route::get('/', [PublicSiteController::class, 'home'])->name('home');
Route::get('aspirants', [PublicSiteController::class, 'aspirants'])->name('public.aspirants');
Route::get('aspirants/{aspirant}/photo', [PublicSiteController::class, 'photo'])->name('public.aspirants.photo');
Route::get('about', [PublicSiteController::class, 'about'])->name('public.about');
Route::get('priorities', [PublicSiteController::class, 'priorities'])->name('public.priorities');
Route::get('contact', [PublicSiteController::class, 'contact'])->name('public.contact');

/*
|--------------------------------------------------------------------------
| Guest + authentication (login, register, forgot / reset password, logout)
|--------------------------------------------------------------------------
*/
require __DIR__.'/auth.php';

/*
|--------------------------------------------------------------------------
| Signed-in entry points
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {
    // Profile pictures (see AvatarController: works without the public/storage link).
    Route::get('avatars/{file}', \App\Http\Controllers\AvatarController::class)
        ->where('file', '[A-Za-z0-9_\-]+\.(jpg|jpeg|png|webp|gif)')->name('avatars.show');

    Route::get('dashboard', DashboardController::class)->name('dashboard');
    // The dashboard route always renders the caller's own dashboard (see App\Support\Access).
    Route::get('portal', [PortalController::class, 'home'])->middleware('area:portal')->name('portal.home');
});

/*
|--------------------------------------------------------------------------
| Dashboard modules (members, coordinators, results, location options, ...)
|--------------------------------------------------------------------------
*/
require __DIR__.'/dashboard.php';

/*
|--------------------------------------------------------------------------
| Account settings (profile + password)
|--------------------------------------------------------------------------
*/
require __DIR__.'/settings.php';
