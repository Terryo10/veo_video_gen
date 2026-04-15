<?php

namespace App\Services;

use App\Models\VideoGeneration;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class GeminiVeoService
{
    protected string $apiKey;
    protected string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta';

    public function __construct()
    {
        $this->apiKey = config('gemini.api_key');
    }

    // ─── Video Generation ─────────────────────────────────────────────────────

    /**
     * Submit a video generation request and return the long-running operation name.
     */
    public function generateVideo(VideoGeneration $generation): string
    {
        $payload = $this->buildPayload($generation);

        Log::info('[GeminiVeo] Submitting generation request', [
            'generation_id' => $generation->id,
            'model'         => $generation->model,
            'endpoint'      => "{$this->baseUrl}/models/{$generation->model}:generateVideos",
            'payload'       => $payload,
        ]);

        $response = Http::withoutVerifying()
            ->timeout(60)
            ->contentType('application/json')
            ->post(
                "{$this->baseUrl}/models/{$generation->model}:generateVideos?key={$this->apiKey}",
                $payload
            );

        Log::info('[GeminiVeo] Raw API response', [
            'generation_id' => $generation->id,
            'status'        => $response->status(),
            'headers'       => $response->headers(),
            'body'          => $response->body(),
        ]);

        $this->throwIfError($response, 'generateVideo');

        $data = $response->json();

        $operationName = data_get($data, 'name')
            ?? data_get($data, 'operationName')
            ?? throw new \RuntimeException(
                'No operation name in response. Full body: ' . $response->body()
            );

        Log::info('[GeminiVeo] Generation submitted successfully', [
            'generation_id'  => $generation->id,
            'operation_name' => $operationName,
        ]);

        return $operationName;
    }

    /**
     * Poll a long-running operation.
     * Returns null if still in progress, or the full data array when done.
     */
    public function pollOperation(string $operationName): ?array
    {
        // The operation name comes back as e.g. "operations/xyz" — keep it as-is
        $response = Http::withoutVerifying()
            ->timeout(30)
            ->get("{$this->baseUrl}/{$operationName}?key={$this->apiKey}");

        Log::debug('[GeminiVeo] Poll response', [
            'operation' => $operationName,
            'status'    => $response->status(),
            'done'      => data_get($response->json(), 'done', false),
        ]);

        $this->throwIfError($response, 'pollOperation');

        $data = $response->json();

        return data_get($data, 'done', false) ? $data : null;
    }

    /**
     * Download the generated video and store it in local disk.
     * Returns the storage path.
     */
    public function downloadAndStoreVideo(array $operationData, VideoGeneration $generation): string
    {
        Log::info('[GeminiVeo] Operation complete, extracting video', [
            'generation_id' => $generation->id,
            'response_keys' => array_keys($operationData['response'] ?? []),
        ]);

        // ── Try URI-based video first ──────────────────────────────────────
        $uri = data_get($operationData, 'response.generateVideoResponse.generatedSamples.0.video.uri')
            ?? data_get($operationData, 'response.generatedSamples.0.video.uri')
            ?? data_get($operationData, 'response.videos.0.uri');

        if ($uri) {
            $response = Http::withoutVerifying()
                ->timeout(300)
                ->get($uri . '?key=' . $this->apiKey); // GCS URIs need the key

            if ($response->failed()) {
                // Try Bearer auth as fallback
                $response = Http::withoutVerifying()
                    ->timeout(300)
                    ->withToken($this->apiKey)
                    ->get($uri);
            }

            if ($response->successful()) {
                $path = "videos/user_{$generation->user_id}/{$generation->id}.mp4";
                Storage::put($path, $response->body());
                Log::info('[GeminiVeo] Video stored from URI', ['path' => $path]);
                return $path;
            }
        }

        // ── Try base64-encoded video ───────────────────────────────────────
        $base64 = data_get($operationData, 'response.generateVideoResponse.generatedSamples.0.video.bytesBase64Encoded')
            ?? data_get($operationData, 'response.generatedSamples.0.video.bytesBase64Encoded')
            ?? data_get($operationData, 'response.videos.0.bytesBase64Encoded');

        if ($base64) {
            $path = "videos/user_{$generation->user_id}/{$generation->id}.mp4";
            Storage::put($path, base64_decode($base64));
            Log::info('[GeminiVeo] Video stored from base64', ['path' => $path]);
            return $path;
        }

        Log::error('[GeminiVeo] Could not extract video from operation', [
            'operation_data' => $operationData,
        ]);

        throw new \RuntimeException(
            'Could not extract video from completed operation. Check logs for full response.'
        );
    }

    // ─── Payload Builder ──────────────────────────────────────────────────────

    protected function buildPayload(VideoGeneration $generation): array
    {
        // Gemini VEO API payload format
        $payload = [
            'prompt' => [
                'text' => $generation->prompt,
            ],
            'generationConfig' => [
                'numberOfVideos'  => 1,
                'durationSeconds' => (int) $generation->duration_seconds,
                'aspectRatio'     => $generation->aspect_ratio,
                'resolution'      => $generation->resolution,
            ],
        ];

        if ($generation->negative_prompt) {
            $payload['generationConfig']['negativePrompt'] = $generation->negative_prompt;
        }

        // Reference image (first uploaded image)
        $image = $generation->images()->first();
        if ($image) {
            $payload['prompt']['image'] = [
                'bytesBase64Encoded' => $image->base64,
                'mimeType'           => $image->mime_type,
            ];
        }

        return $payload;
    }

    // ─── Error Handling ───────────────────────────────────────────────────────

    protected function throwIfError(Response $response, string $context): void
    {
        if (! $response->failed()) {
            return;
        }

        // Try to extract a meaningful error message in order of preference
        $message = data_get($response->json(), 'error.message')
            ?? data_get($response->json(), 'error.status')
            ?? data_get($response->json(), 'message')
            ?? (strlen($response->body()) < 500 ? $response->body() : null)
            ?? "HTTP {$response->status()} — see logs for full response";

        Log::error("[GeminiVeo] API error in {$context}", [
            'http_status'  => $response->status(),
            'error_message'=> $message,
            'full_body'    => $response->body(),
        ]);

        throw new \RuntimeException("Gemini VEO API error ({$context}): {$message}");
    }

    // ─── Diagnostics ──────────────────────────────────────────────────────────

    /**
     * Quick connectivity test — lists available models.
     * Returns ['ok' => true] or ['ok' => false, 'error' => '...']
     */
    public function testConnection(): array
    {
        try {
            $response = Http::withoutVerifying()
                ->timeout(10)
                ->get("{$this->baseUrl}/models?key={$this->apiKey}");

            if ($response->successful()) {
                $models = collect(data_get($response->json(), 'models', []))
                    ->pluck('name')
                    ->filter(fn($n) => str_contains($n, 'veo'))
                    ->values()
                    ->all();

                return ['ok' => true, 'veo_models' => $models];
            }

            return [
                'ok'    => false,
                'error' => data_get($response->json(), 'error.message', $response->body()),
                'status'=> $response->status(),
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    public function getAvailableModels(): array
    {
        return [
            'veo-2.0-generate-preview' => 'Veo 2 (Preview)',
            'veo-001'                  => 'Veo 1',
        ];
    }
}
