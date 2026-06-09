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
     * Submit a video generation request via predictLongRunning.
     * Returns the operation name for polling.
     */
    public function generateVideo(VideoGeneration $generation): string
    {
        $payload = $this->buildPayload($generation);
        $url     = "{$this->baseUrl}/models/{$generation->model}:predictLongRunning?key={$this->apiKey}";

        Log::info('[GeminiVeo] Submitting predictLongRunning request', [
            'generation_id' => $generation->id,
            'model'         => $generation->model,
            'url'           => $url,
            'payload'       => $payload,
        ]);

        $response = Http::withoutVerifying()
            ->timeout(60)
            ->post($url, $payload);

        Log::info('[GeminiVeo] Raw API response', [
            'generation_id' => $generation->id,
            'status'        => $response->status(),
            'body'          => $response->body(),
        ]);

        $this->throwIfError($response, 'generateVideo');

        $data = $response->json();

        // predictLongRunning returns { "name": "operations/abc..." }
        $operationName = data_get($data, 'name')
            ?? throw new \RuntimeException(
                'No operation name in response. Body: ' . $response->body()
            );

        Log::info('[GeminiVeo] Operation started', [
            'generation_id'  => $generation->id,
            'operation_name' => $operationName,
        ]);

        return $operationName;
    }

    /**
     * Poll a long-running operation.
     * Returns null while still running, full data array when done.
     */
    public function pollOperation(string $operationName): ?array
    {
        // Operation name comes back as e.g. "operations/xyz" — use as-is
        $url = "{$this->baseUrl}/{$operationName}?key={$this->apiKey}";

        $response = Http::withoutVerifying()
            ->timeout(30)
            ->get($url);

        Log::debug('[GeminiVeo] Poll response', [
            'operation' => $operationName,
            'status'    => $response->status(),
            'body'      => $response->body(),
        ]);

        $this->throwIfError($response, 'pollOperation');

        $data = $response->json();

        return data_get($data, 'done', false) ? $data : null;
    }

    /**
     * Extract the video from a completed operation and store it.
     * Returns the storage path.
     */
    public function downloadAndStoreVideo(array $operationData, VideoGeneration $generation): string
    {
        Log::info('[GeminiVeo] Extracting video from completed operation', [
            'generation_id'  => $generation->id,
            'operation_keys' => array_keys($operationData),
            'response'       => $operationData['response'] ?? null,
        ]);

        $dir = "videos/user_{$generation->user_id}";

        // ── 1. Base64-encoded video (most common for Gemini API Veo) ──────────
        $base64 = data_get($operationData, 'response.generateVideoResponse.generatedSamples.0.video.bytesBase64Encoded')
            ?: data_get($operationData, 'response.generatedSamples.0.video.bytesBase64Encoded')
            ?: data_get($operationData, 'response.videos.0.bytesBase64Encoded')
            ?: data_get($operationData, 'generateVideoResponse.generatedSamples.0.video.bytesBase64Encoded');

        if ($base64) {
            $path = "{$dir}/{$generation->id}.mp4";
            Storage::disk('public')->put($path, base64_decode($base64));
            Log::info('[GeminiVeo] Stored video from base64', ['path' => $path]);
            return $path;
        }

        // ── 2. URI-based video (GCS bucket link) ──────────────────────────────
        $uri = data_get($operationData, 'response.generateVideoResponse.generatedSamples.0.video.uri')
            ?: data_get($operationData, 'response.generatedSamples.0.video.uri')
            ?: data_get($operationData, 'response.videos.0.uri');

        if ($uri) {
            // Append key for authenticated GCS download
            $downloadUrl = str_contains($uri, '?') ? $uri . '&key=' . $this->apiKey : $uri . '?key=' . $this->apiKey;

            $response = Http::withoutVerifying()->timeout(300)->get($downloadUrl);

            if ($response->failed()) {
                // Fallback: try Bearer auth
                $response = Http::withoutVerifying()->timeout(300)->withToken($this->apiKey)->get($uri);
            }

            if ($response->successful()) {
                $path = "{$dir}/{$generation->id}.mp4";
                Storage::disk('public')->put($path, $response->body());
                Log::info('[GeminiVeo] Stored video from URI', ['path' => $path]);
                return $path;
            }
        }

        // Dump full operation for debugging
        Log::error('[GeminiVeo] Could not find video in operation response', [
            'operation_data' => $operationData,
        ]);

        throw new \RuntimeException(
            'Could not extract video from completed operation — see laravel.log for full response structure.'
        );
    }

    // ─── Payload Builder ──────────────────────────────────────────────────────

    /**
     * Build the predictLongRunning payload for Veo.
     * Format: { instances: [{ prompt, image? }], parameters: { ... } }
     */
    protected function buildPayload(VideoGeneration $generation): array
    {
        $instance = ['prompt' => $generation->prompt];

        // Attach reference image if present and readable
        $image = $generation->images()->first();
        if ($image && $image->base64) {
            $instance['image'] = [
                'bytesBase64Encoded' => $image->base64,
                'mimeType'           => $image->mime_type,
            ];
            Log::info('[GeminiVeo] Attaching reference image', [
                'image_id'   => $image->id,
                'mime_type'  => $image->mime_type,
                'base64_len' => strlen($image->base64),
            ]);
        }

        $parameters = [
            'aspectRatio'     => $generation->aspect_ratio,
            'durationSeconds' => (int) $generation->duration_seconds,
            'sampleCount'     => 1,
        ];

        if ($generation->negative_prompt) {
            $parameters['negativePrompt'] = $generation->negative_prompt;
        }

        return [
            'instances'  => [$instance],
            'parameters' => $parameters,
        ];
    }

    // ─── Error Handling ───────────────────────────────────────────────────────

    protected function throwIfError(Response $response, string $context): void
    {
        if (! $response->failed()) {
            return;
        }

        $status = $response->status();
        $body   = $response->body();
        $json   = $response->json() ?? [];

        $apiMessage = data_get($json, 'error.message')
            ?: data_get($json, 'error.status')
            ?: data_get($json, 'message')
            ?: '';

        $message = "HTTP {$status}";
        if ($apiMessage) {
            $message .= " — {$apiMessage}";
        } elseif (strlen($body) > 0) {
            $message .= ' — ' . substr(strip_tags($body), 0, 300);
        }

        Log::error("[GeminiVeo] API error in {$context}", [
            'http_status' => $status,
            'message'     => $message,
            'body'        => $body,
        ]);

        throw new \RuntimeException("Gemini VEO API error ({$context}): {$message}");
    }

    // ─── Model List ───────────────────────────────────────────────────────────

    public function getAvailableModels(): array
    {
        return [
            'veo-3.1-generate-preview'      => 'Veo 3.1 (Preview)',
            'veo-3.1-fast-generate-preview' => 'Veo 3.1 Fast (Preview)',
            'veo-3.1-lite-generate-preview' => 'Veo 3.1 Lite (Preview)',
            'veo-3.0-generate-001'          => 'Veo 3.0',
            'veo-3.0-fast-generate-001'     => 'Veo 3.0 Fast',
            'veo-2.0-generate-001'          => 'Veo 2.0 (billing required)',
        ];
    }
}
