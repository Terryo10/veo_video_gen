<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    // VEO Studio
    Route::get('studio', \App\Livewire\VideoGenerator::class)->name('studio');

    // API connectivity test — remove this route once working
    Route::get('studio/test-api', function () {
        $result = app(\App\Services\GeminiVeoService::class)->testConnection();
        return response()->json($result, $result['ok'] ? 200 : 400);
    })->name('studio.test-api');
});

require __DIR__.'/settings.php';
