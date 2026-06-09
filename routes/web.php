<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    // VEO Studio
    Route::get('studio', \App\Livewire\VideoGenerator::class)->name('studio');

    // API diagnostics — remove once working
    Route::get('studio/test-api', function () {
        $key     = config('gemini.api_key');
        $baseUrl = 'https://generativelanguage.googleapis.com/v1beta';

        $results = [];

        // 1. List all available models
        $modelsResp = \Illuminate\Support\Facades\Http::withoutVerifying()
            ->timeout(10)
            ->get("{$baseUrl}/models?key={$key}");

        $results['models_endpoint'] = [
            'status' => $modelsResp->status(),
            'body'   => $modelsResp->json() ?? $modelsResp->body(),
        ];

        // 2. Try exact model lookup for veo-2.0-generate-preview
        $modelResp = \Illuminate\Support\Facades\Http::withoutVerifying()
            ->timeout(10)
            ->get("{$baseUrl}/models/veo-2.0-generate-preview?key={$key}");

        $results['veo2_preview_model'] = [
            'status' => $modelResp->status(),
            'body'   => $modelResp->json() ?? $modelResp->body(),
        ];

        // 3. Try veo-2.0-generate-001 (stable name)
        $modelResp2 = \Illuminate\Support\Facades\Http::withoutVerifying()
            ->timeout(10)
            ->get("{$baseUrl}/models/veo-2.0-generate-001?key={$key}");

        $results['veo2_001_model'] = [
            'status' => $modelResp2->status(),
            'body'   => $modelResp2->json() ?? $modelResp2->body(),
        ];

        // 4. Try v1alpha instead of v1beta
        $alphaResp = \Illuminate\Support\Facades\Http::withoutVerifying()
            ->timeout(10)
            ->get("https://generativelanguage.googleapis.com/v1alpha/models/veo-2.0-generate-preview?key={$key}");

        $results['veo2_v1alpha'] = [
            'status' => $alphaResp->status(),
            'body'   => $alphaResp->json() ?? $alphaResp->body(),
        ];

        // Extract just veo models from the list for easy reading
        $allModels = collect(data_get($modelsResp->json(), 'models', []))->pluck('name');
        $results['all_model_names'] = $allModels->all();
        $results['veo_models']      = $allModels->filter(fn($n) => str_contains(strtolower($n), 'veo'))->values()->all();
        $results['key_prefix']      = substr($key, 0, 8) . '...';

        return response()->json($results, 200, [], JSON_PRETTY_PRINT);
    })->name('studio.test-api');
});

require __DIR__.'/settings.php';
