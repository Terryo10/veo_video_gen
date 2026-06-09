<?php

namespace App\Livewire;

use App\Jobs\GenerateVideoJob;
use App\Models\GenerationImage;
use App\Models\VideoGeneration;
use App\Services\GeminiVeoService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\On;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

class VideoGenerator extends Component
{
    use WithFileUploads;

    // ─── Form State ───────────────────────────────────────────────────────────

    #[Validate('required|string|min:10|max:2000')]
    public string $prompt = '';

    #[Validate('nullable|string|max:500')]
    public string $negativePrompt = '';

    #[Validate('required|in:veo-3.1-generate-preview,veo-3.1-fast-generate-preview,veo-3.1-lite-generate-preview,veo-3.0-generate-001,veo-3.0-fast-generate-001,veo-2.0-generate-001')]
    public string $model = 'veo-3.0-fast-generate-001';

    #[Validate('required|in:5,8,15,30')]
    public int $durationSeconds = 8;

    #[Validate('required|in:16:9,9:16,1:1')]
    public string $aspectRatio = '16:9';

    #[Validate('required|in:720p,1080p')]
    public string $resolution = '1080p';

    // ─── Upload State ─────────────────────────────────────────────────────────

    #[Validate(['uploadedImages.*' => 'image|max:10240'])] // 10MB per image
    public array $uploadedImages = [];

    /** Persisted image records for the current session (before generation) */
    public array $stagedImages = [];

    // ─── UI State ─────────────────────────────────────────────────────────────

    public bool $isGenerating  = false;
    public ?int $activeGenerationId = null;
    public ?int $previewGenerationId = null;
    public string $statusMessage = '';
    public bool $showSettings = false;

    // ─── Lifecycle ────────────────────────────────────────────────────────────

    public function mount(): void
    {
        // Restore any in-progress generations for this user
        $inProgress = VideoGeneration::forUser(Auth::id())
            ->pending()
            ->latest()
            ->first();

        if ($inProgress) {
            $this->activeGenerationId = $inProgress->id;
            $this->isGenerating       = true;
            $this->statusMessage      = 'Resuming generation…';
        }
    }

    // ─── Image Handling ───────────────────────────────────────────────────────

    public function updatedUploadedImages(): void
    {
        $this->validateOnly('uploadedImages.*');

        foreach ($this->uploadedImages as $image) {
            $path = $image->store("generation-images/user_" . Auth::id(), 'public');

            $record = GenerationImage::create([
                'user_id'       => Auth::id(),
                'original_name' => $image->getClientOriginalName(),
                'path'          => $path,
                'mime_type'     => $image->getMimeType(),
                'file_size'     => $image->getSize(),
                'role'          => 'reference',
                'sort_order'    => count($this->stagedImages),
            ]);

            $this->stagedImages[] = [
                'id'            => $record->id,
                'url'           => Storage::disk('public')->url($path),
                'original_name' => $image->getClientOriginalName(),
                'file_size'     => $record->file_size_formatted,
                'role'          => 'reference',
            ];
        }

        $this->uploadedImages = [];
    }

    public function removeImage(int $imageId): void
    {
        $image = GenerationImage::find($imageId);
        if ($image && $image->user_id === Auth::id()) {
            Storage::disk('public')->delete($image->path);
            $image->delete();
        }

        $this->stagedImages = array_values(
            array_filter($this->stagedImages, fn($img) => $img['id'] !== $imageId)
        );
    }

    public function updateImageRole(int $imageId, string $role): void
    {
        GenerationImage::where('id', $imageId)
            ->where('user_id', Auth::id())
            ->update(['role' => $role]);

        foreach ($this->stagedImages as &$img) {
            if ($img['id'] === $imageId) {
                $img['role'] = $role;
                break;
            }
        }
    }

    // ─── Generation ───────────────────────────────────────────────────────────

    public function generate(): void
    {
        $this->validate();

        if ($this->isGenerating) {
            $this->addError('prompt', 'A generation is already in progress.');
            return;
        }

        $generation = VideoGeneration::create([
            'user_id'          => Auth::id(),
            'prompt'           => $this->prompt,
            'negative_prompt'  => $this->negativePrompt ?: null,
            'model'            => $this->model,
            'duration_seconds' => $this->durationSeconds,
            'aspect_ratio'     => $this->aspectRatio,
            'resolution'       => $this->resolution,
            'status'           => 'pending',
        ]);

        // Attach staged images to this generation
        if (! empty($this->stagedImages)) {
            GenerationImage::whereIn('id', array_column($this->stagedImages, 'id'))
                ->update(['video_generation_id' => $generation->id]);
        }

        $this->activeGenerationId  = $generation->id;
        $this->previewGenerationId = $generation->id;
        $this->isGenerating        = true;
        $this->statusMessage       = 'Submitting to Gemini VEO…';
        $this->stagedImages        = [];

        GenerateVideoJob::dispatch($generation);

        $this->dispatch('generation-started', id: $generation->id);
    }

    // ─── Polling ──────────────────────────────────────────────────────────────

    /**
     * Called by the front-end polling interval every 5 seconds while generating.
     */
    #[On('poll-generation-status')]
    public function pollStatus(): void
    {
        if (! $this->activeGenerationId) {
            return;
        }

        $generation = VideoGeneration::find($this->activeGenerationId);

        if (! $generation) {
            $this->resetGeneratingState();
            return;
        }

        $this->statusMessage = match ($generation->status) {
            'pending'    => 'Queued — waiting for worker…',
            'processing' => "Processing… (poll #{$generation->poll_attempts})",
            'completed'  => 'Video ready!',
            'failed'     => 'Generation failed.',
            default      => 'Unknown status.',
        };

        if ($generation->isCompleted() || $generation->isFailed()) {
            $this->isGenerating = false;
            $this->dispatch('generation-finished', id: $generation->id, status: $generation->status);
        }
    }

    // ─── Preview Panel ────────────────────────────────────────────────────────

    public function previewGeneration(int $id): void
    {
        $this->previewGenerationId = $id;
    }

    public function getPreviewGeneration(): ?VideoGeneration
    {
        return $this->previewGenerationId
            ? VideoGeneration::find($this->previewGenerationId)
            : null;
    }

    // ─── History ──────────────────────────────────────────────────────────────

    public function deleteGeneration(int $id): void
    {
        $generation = VideoGeneration::where('id', $id)
            ->where('user_id', Auth::id())
            ->first();

        if (! $generation) return;

        // Delete video file
        if ($generation->video_path) {
            Storage::delete($generation->video_path);
        }

        // Delete associated images
        foreach ($generation->images as $image) {
            Storage::disk('public')->delete($image->path);
            $image->delete();
        }

        $generation->delete();

        if ($this->previewGenerationId === $id) {
            $this->previewGenerationId = null;
        }

        if ($this->activeGenerationId === $id) {
            $this->resetGeneratingState();
        }
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    protected function resetGeneratingState(): void
    {
        $this->isGenerating       = false;
        $this->activeGenerationId = null;
        $this->statusMessage      = '';
    }

    public function getAvailableModels(): array
    {
        return app(GeminiVeoService::class)->getAvailableModels();
    }

    // ─── Render ───────────────────────────────────────────────────────────────

    public function render()
    {
        $history = VideoGeneration::forUser(Auth::id())
            ->with('images')
            ->latest()
            ->limit(20)
            ->get();

        return view('livewire.video-generator', [
            'history'         => $history,
            'previewItem'     => $this->getPreviewGeneration(),
            'availableModels' => $this->getAvailableModels(),
        ]);
    }
}
