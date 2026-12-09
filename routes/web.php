<?php
use Illuminate\Support\Facades\App;

use Illuminate\Support\Facades\Route;
Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');


Route::get('/greeting/{locale}', function (string $locale) {

    if (! in_array($locale, ['id', 'en'])) {
        abort(400);
    }

    App::setLocale($locale);

    return __('dashboard');
});
Route::middleware(['auth', 'verified'])->group(function () {

    // Pintu masuk setelah login: arahkan sesuai role
    Route::get('dashboard', function () {
        return auth()->user()->role === 'member'
            ? redirect()->route('catalog')
            : view('dashboard');
    })->name('dashboard');

    // Admin saja
    Route::middleware('role:admin')->group(function () {
        Route::livewire('users', 'users')->name('users');
        Route::livewire('/reports', 'reports')->name('reports');
        Route::livewire('/activity-logs', 'activity-logs')
        ->name('activity-logs');
    });

    // Admin dan petugas
    Route::middleware('role:admin,petugas')->group(function () {
        Route::livewire('categories', 'categories')->name('categories');
        Route::livewire('books', 'books')->name('books');
    });

    // Member saja
    Route::middleware('role:member')->group(function () {
        Route::livewire('catalog', 'catalog')->name('catalog');
    });

    // Semua role (isinya menyesuaikan role di dalam komponen)
    Route::livewire('loans', 'loans')->name('loans');
});

require __DIR__.'/settings.php';
