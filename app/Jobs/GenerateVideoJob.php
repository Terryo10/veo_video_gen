<?php

namespace App\Jobs;

use App\Models\VideoGeneration;
use App\Services\GeminiVeoService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GenerateVideoJob implements ShouldQueue
{
    use Queueable, InteractsWithQueue, SerializesModels;

    public int $tries   = 1;         // Don't retry — we handle polling ourselves
    public int $timeout = 600;       // 10 min max for the whole job

    // Max polling attempts before giving up (each attempt waits ~15s)
    protected const MAX_POLL_ATTEMPTS = 40;
    protected const POLL_INTERVAL_SECONDS = 15;

    public function __construct(
        public readonly VideoGeneration $generation
    ) {}

    public function handle(GeminiVeoService $veo): void
    {
        Log::info('[GenerateVideoJob] Starting', ['id' => $this->generation->id]);

        try {
            // ── 1. Submit generation request ──────────────────────────────────
            $operationName = $veo->generateVideo($this->generation);
            $this->generation->markProcessing($operationName);

            // ── 2. Poll until complete ─────────────────────────────────────────
            $attempts = 0;
            $result   = null;

            while ($attempts < self::MAX_POLL_ATTEMPTS) {
                sleep(self::POLL_INTERVAL_SECONDS);
                $attempts++;

                $this->generation->increment('poll_attempts');

                Log::info('[GenerateVideoJob] Polling', [
                    'id'      => $this->generation->id,
                    'attempt' => $attempts,
                ]);

                $result = $veo->pollOperation($operationName);

                if ($result !== null) {
                    break; // Operation finished
                }
            }

            if ($result === null) {
                throw new \RuntimeException(
                    "Video generation timed out after {$attempts} polling attempts."
                );
            }

            // ── 3. Check for API-level error in result ─────────────────────────
            if (isset($result['error'])) {
                $errorMsg = $result['error']['message'] ?? 'Unknown Gemini API error';
                throw new \RuntimeException($errorMsg);
            }

            // ── 4. Download & store the video ──────────────────────────────────
            $videoPath = $veo->downloadAndStoreVideo($result, $this->generation);

            $this->generation->markCompleted($videoPath);

            Log::info('[GenerateVideoJob] Completed successfully', [
                'id'         => $this->generation->id,
                'video_path' => $videoPath,
            ]);

        } catch (\Throwable $e) {
            $detail = $e->getMessage()
                . ' | ' . class_basename($e)
                . ' in ' . basename($e->getFile()) . ':' . $e->getLine();

            Log::error('[GenerateVideoJob] Failed', [
                'id'        => $this->generation->id,
                'error'     => $e->getMessage(),
                'exception' => $detail,
                'trace'     => $e->getTraceAsString(),
            ]);

            $this->generation->markFailed($detail);
        }
    }
}
