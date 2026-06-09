<div
    x-data="{
        pollingInterval: null,
        startPolling() {
            this.stopPolling();
            this.pollingInterval = setInterval(() => {
                $wire.dispatch('poll-generation-status');
            }, 5000);
        },
        stopPolling() {
            if (this.pollingInterval) { clearInterval(this.pollingInterval); this.pollingInterval = null; }
        }
    }"
    x-init="
        if ($wire.isGenerating) startPolling();
        $watch('$wire.isGenerating', v => v ? startPolling() : stopPolling());
    "
    @generation-finished.window="stopPolling()"
    class="-m-6 lg:-m-8 flex flex-col"
>

    {{-- ── Page Header ─────────────────────────────────────────────────── --}}
    <div class="flex items-center justify-between px-6 py-4 border-b border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900">
        <div class="flex items-center gap-3">
            <div class="flex items-center justify-center size-8 rounded-lg bg-violet-600 shadow-lg shadow-violet-600/30">
                <svg class="size-4 text-white shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.069A1 1 0 0121 8.82v6.36a1 1 0 01-1.447.894L15 14M3 8a2 2 0 012-2h10a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V8z"/>
                </svg>
            </div>
            <div>
                <h1 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100 leading-none">VEO Studio</h1>
                <p class="text-xs text-zinc-500 mt-0.5">Gemini Video Generation</p>
            </div>
        </div>

        @if($isGenerating)
        <div class="flex items-center gap-2 text-xs text-violet-600 dark:text-violet-400 bg-violet-50 dark:bg-violet-500/10 border border-violet-200 dark:border-violet-500/20 px-3 py-1.5 rounded-full">
            <svg class="size-3 animate-spin shrink-0" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
            </svg>
            {{ $statusMessage }}
        </div>
        @endif
    </div>

    {{-- ── Two-column workspace ─────────────────────────────────────────── --}}
    <div class="flex bg-zinc-50 dark:bg-zinc-800" style="height: calc(100vh - 112px)">

        {{-- ════════════════════════════════════════════════════════════════ --}}
        {{-- LEFT PANEL — Creator                                            --}}
        {{-- ════════════════════════════════════════════════════════════════ --}}
        <div class="w-96 flex-shrink-0 flex flex-col border-r border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 overflow-y-auto">

            {{-- Prompt ──────────────────────────────────────────────────── --}}
            <div class="p-4 border-b border-zinc-100 dark:border-zinc-800">
                <label class="block text-xs font-medium text-zinc-500 uppercase tracking-widest mb-2">Prompt</label>
                <textarea
                    wire:model="prompt"
                    rows="6"
                    placeholder="Describe your video… e.g. 'Slow-motion macro of a water droplet on a dark surface, golden hour light'"
                    class="w-full bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 text-sm placeholder-zinc-400 dark:placeholder-zinc-600 border border-zinc-200 dark:border-zinc-700 rounded-xl p-3 resize-none focus:outline-none focus:ring-2 focus:ring-violet-500 focus:border-violet-500 leading-relaxed transition"
                ></textarea>
                @error('prompt')
                    <p class="mt-1.5 text-xs text-red-500">{{ $message }}</p>
                @enderror

                {{-- Suggestions --}}
                <div class="flex flex-wrap gap-1.5 mt-3">
                    @foreach(['Cinematic drone', 'Slow motion water', 'Neon timelapse', 'Macro nature', 'Light trails'] as $s)
                    <button wire:click="$set('prompt', '{{ $s }}: ')" type="button"
                        class="text-xs px-2.5 py-1 rounded-full bg-zinc-100 dark:bg-zinc-800 hover:bg-violet-50 dark:hover:bg-violet-500/10 text-zinc-500 dark:text-zinc-400 hover:text-violet-600 dark:hover:text-violet-400 border border-zinc-200 dark:border-zinc-700 hover:border-violet-300 dark:hover:border-violet-600 transition">
                        {{ $s }}
                    </button>
                    @endforeach
                </div>
            </div>

            {{-- Negative Prompt ──────────────────────────────────────────── --}}
            <div class="p-4 border-b border-zinc-100 dark:border-zinc-800">
                <label class="block text-xs font-medium text-zinc-500 uppercase tracking-widest mb-2">
                    Negative Prompt <span class="normal-case text-zinc-400 dark:text-zinc-600 font-normal">— optional</span>
                </label>
                <input wire:model="negativePrompt" type="text"
                    placeholder="e.g. blurry, text, watermark, low quality"
                    class="w-full bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-zinc-100 text-sm placeholder-zinc-400 dark:placeholder-zinc-600 border border-zinc-200 dark:border-zinc-700 rounded-xl px-3 py-2.5 focus:outline-none focus:ring-2 focus:ring-violet-500 focus:border-violet-500 transition"/>
            </div>

            {{-- Settings ─────────────────────────────────────────────────── --}}
            <div x-data="{ open: false }" class="border-b border-zinc-100 dark:border-zinc-800">
                <button @click="open = !open" type="button"
                    class="w-full flex items-center justify-between px-4 py-3 text-xs font-medium text-zinc-500 uppercase tracking-widest hover:text-zinc-700 dark:hover:text-zinc-300 transition">
                    <span>Settings</span>
                    <svg :class="open && 'rotate-180'" class="size-4 shrink-0 text-zinc-400 transition-transform duration-200" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                    </svg>
                </button>

                <div x-show="open" x-cloak class="px-4 pb-4 grid grid-cols-2 gap-3">

                    <div class="col-span-2">
                        <label class="block text-xs text-zinc-500 mb-1.5">Model</label>
                        <select wire:model="model"
                            class="w-full bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-zinc-200 text-sm border border-zinc-200 dark:border-zinc-700 rounded-xl px-3 py-2 focus:outline-none focus:ring-2 focus:ring-violet-500 focus:border-violet-500 transition">
                            @foreach($availableModels as $val => $label)
                                <option value="{{ $val }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs text-zinc-500 mb-1.5">Duration</label>
                        <select wire:model="durationSeconds"
                            class="w-full bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-zinc-200 text-sm border border-zinc-200 dark:border-zinc-700 rounded-xl px-3 py-2 focus:outline-none focus:ring-2 focus:ring-violet-500 transition">
                            <option value="5">5 s</option>
                            <option value="8">8 s</option>
                            <option value="15">15 s</option>
                            <option value="30">30 s</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs text-zinc-500 mb-1.5">Aspect Ratio</label>
                        <select wire:model="aspectRatio"
                            class="w-full bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-zinc-200 text-sm border border-zinc-200 dark:border-zinc-700 rounded-xl px-3 py-2 focus:outline-none focus:ring-2 focus:ring-violet-500 transition">
                            <option value="16:9">16 : 9</option>
                            <option value="9:16">9 : 16</option>
                            <option value="1:1">1 : 1</option>
                        </select>
                    </div>

                    <div class="col-span-2">
                        <label class="block text-xs text-zinc-500 mb-1.5">Resolution</label>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach(['720p', '1080p'] as $res)
                            <label class="flex items-center justify-center gap-2 py-2 rounded-xl border cursor-pointer text-sm font-medium transition
                                {{ $resolution === $res
                                    ? 'border-violet-500 bg-violet-50 dark:bg-violet-500/10 text-violet-600 dark:text-violet-400'
                                    : 'border-zinc-200 dark:border-zinc-700 text-zinc-500 hover:border-zinc-300 dark:hover:border-zinc-600 hover:text-zinc-700 dark:hover:text-zinc-300' }}">
                                <input type="radio" wire:model="resolution" value="{{ $res }}" class="sr-only"/>
                                {{ $res }}
                            </label>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            {{-- Image Upload ─────────────────────────────────────────────── --}}
            <div class="p-4 border-b border-zinc-100 dark:border-zinc-800 flex-1">
                <label class="block text-xs font-medium text-zinc-500 uppercase tracking-widest mb-3">
                    Reference Images <span class="normal-case font-normal text-zinc-400 dark:text-zinc-600">— optional</span>
                </label>

                <label
                    x-data="{ dragging: false }"
                    @dragover.prevent="dragging = true"
                    @dragleave.prevent="dragging = false"
                    @drop.prevent="dragging = false; $refs.fi.files = $event.dataTransfer.files; $refs.fi.dispatchEvent(new Event('change'))"
                    :class="dragging
                        ? 'border-violet-500 bg-violet-50 dark:bg-violet-500/5'
                        : 'border-zinc-300 dark:border-zinc-700 hover:border-zinc-400 dark:hover:border-zinc-600'"
                    class="flex flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed p-5 cursor-pointer transition text-center">
                    <input x-ref="fi" wire:model="uploadedImages" type="file" accept="image/*" multiple class="sr-only"/>
                    <div class="size-9 rounded-xl bg-zinc-100 dark:bg-zinc-800 flex items-center justify-center">
                        <svg class="size-5 text-zinc-400 dark:text-zinc-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/>
                        </svg>
                    </div>
                    <div>
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">Drop images or <span class="text-violet-600 dark:text-violet-400">browse</span></p>
                        <p class="text-xs text-zinc-400 dark:text-zinc-600 mt-0.5">PNG · JPG · WEBP · up to 10 MB</p>
                    </div>
                    <div wire:loading wire:target="uploadedImages" class="flex items-center gap-1.5 text-xs text-violet-600 dark:text-violet-400 mt-1">
                        <svg class="size-3 animate-spin shrink-0" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                        </svg>
                        Uploading…
                    </div>
                </label>

                @if(!empty($stagedImages))
                <div class="grid grid-cols-4 gap-2 mt-3">
                    @foreach($stagedImages as $img)
                    <div class="relative group rounded-lg overflow-hidden bg-zinc-100 dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 aspect-square">
                        <img src="{{ $img['url'] }}" alt="{{ $img['original_name'] }}" class="w-full h-full object-cover"/>
                        <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition flex items-center justify-center">
                            <button wire:click="removeImage({{ $img['id'] }})"
                                class="size-6 rounded-full bg-red-600 text-white flex items-center justify-center shadow-lg">
                                <svg class="size-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>
                        <div class="absolute bottom-0 inset-x-0 px-1.5 py-1 bg-gradient-to-t from-black/70 to-transparent opacity-0 group-hover:opacity-100 transition">
                            <p class="text-white text-[10px] truncate">{{ $img['original_name'] }}</p>
                        </div>
                    </div>
                    @endforeach
                </div>
                @endif

                @error('uploadedImages.*')
                    <p class="mt-2 text-xs text-red-500">{{ $message }}</p>
                @enderror
            </div>

            {{-- Generate Button ──────────────────────────────────────────── --}}
            <div class="p-4">
                <button wire:click="generate"
                    @if($isGenerating) disabled @endif
                    class="w-full flex items-center justify-center gap-2 py-3 rounded-xl text-sm font-semibold transition
                        {{ $isGenerating
                            ? 'bg-zinc-100 dark:bg-zinc-800 text-zinc-400 cursor-not-allowed'
                            : 'bg-violet-600 hover:bg-violet-500 text-white shadow-lg shadow-violet-600/25 hover:shadow-violet-500/35 active:scale-[0.98]' }}">
                    @if($isGenerating)
                        <svg class="size-4 animate-spin shrink-0" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                        </svg>
                        {{ $statusMessage ?: 'Generating…' }}
                    @else
                        <svg class="size-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.348a1.125 1.125 0 010 1.971l-11.54 6.347a1.125 1.125 0 01-1.667-.985V5.653z"/>
                        </svg>
                        Generate Video
                    @endif
                </button>
            </div>

        </div>{{-- /left panel --}}


        {{-- ════════════════════════════════════════════════════════════════ --}}
        {{-- RIGHT PANEL — Preview + History                                 --}}
        {{-- ════════════════════════════════════════════════════════════════ --}}
        <div class="flex-1 flex flex-col min-w-0 overflow-hidden bg-zinc-50 dark:bg-zinc-800">

            {{-- Preview header --}}
            <div class="flex items-center justify-between px-5 py-3 border-b border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 flex-shrink-0">
                <span class="text-xs font-medium text-zinc-500 uppercase tracking-widest">Preview</span>
                @if($previewItem?->isCompleted() && $previewItem->video_path)
                <a href="{{ Storage::disk('public')->url($previewItem->video_path) }}" download
                    class="flex items-center gap-1.5 text-xs text-violet-600 dark:text-violet-400 hover:text-violet-500 dark:hover:text-violet-300 transition">
                    <svg class="size-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/>
                    </svg>
                    Download
                </a>
                @endif
            </div>

            {{-- Preview body --}}
            <div class="flex-1 flex items-center justify-center p-6 overflow-hidden">

                @if($isGenerating && $previewGenerationId === $activeGenerationId)
                    <div class="text-center space-y-5">
                        <div class="relative mx-auto size-16">
                            <div class="absolute inset-0 rounded-full border-2 border-violet-400/30 animate-ping"></div>
                            <div class="size-16 rounded-full bg-violet-50 dark:bg-violet-600/10 border border-violet-200 dark:border-violet-600/30 flex items-center justify-center">
                                <svg class="size-7 text-violet-500 dark:text-violet-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.069A1 1 0 0121 8.82v6.36a1 1 0 01-1.447.894L15 14M3 8a2 2 0 012-2h10a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V8z"/>
                                </svg>
                            </div>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-zinc-700 dark:text-zinc-200">{{ $statusMessage }}</p>
                            <p class="text-xs text-zinc-400 dark:text-zinc-600 mt-1.5">Usually takes 1–3 minutes</p>
                        </div>
                        <div class="flex items-center justify-center gap-1.5">
                            <div class="size-1.5 rounded-full bg-violet-500 animate-bounce" style="animation-delay:0s"></div>
                            <div class="size-1.5 rounded-full bg-violet-500 animate-bounce" style="animation-delay:0.15s"></div>
                            <div class="size-1.5 rounded-full bg-violet-500 animate-bounce" style="animation-delay:0.3s"></div>
                        </div>
                    </div>

                @elseif($previewItem?->isCompleted() && $previewItem->video_path)
                    <div class="w-full h-full flex flex-col gap-3 max-w-3xl mx-auto">
                        <video controls autoplay loop muted
                            wire:key="preview-video-{{ $previewItem->id }}"
                            x-data
                            x-init="$el.load()"
                            class="w-full flex-1 min-h-0 rounded-xl object-contain bg-black"
                            src="{{ Storage::disk('public')->url($previewItem->video_path) }}">
                        </video>
                        <div class="flex-shrink-0 flex items-center gap-3 px-1">
                            <p class="text-sm text-zinc-700 dark:text-zinc-300 truncate flex-1">{{ $previewItem->display_title }}</p>
                            <span class="text-xs text-zinc-400">{{ $previewItem->model }}</span>
                            <span class="text-xs text-zinc-400">{{ $previewItem->duration_seconds }}s</span>
                            <span class="text-xs text-zinc-400">{{ $previewItem->aspect_ratio }}</span>
                        </div>
                    </div>

                @elseif($previewItem?->isFailed())
                    <div class="text-center space-y-3">
                        <div class="size-14 mx-auto rounded-full bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/20 flex items-center justify-center">
                            <svg class="size-6 text-red-500 dark:text-red-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/>
                            </svg>
                        </div>
                        <div>
                            <p class="text-sm font-semibold text-red-600 dark:text-red-400">Generation Failed</p>
                            <p class="text-xs text-zinc-400 mt-1 max-w-xs">{{ $previewItem->error_message }}</p>
                        </div>
                    </div>

                @else
                    <div class="text-center space-y-3 select-none">
                        <div class="size-14 mx-auto rounded-xl bg-zinc-100 dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 flex items-center justify-center">
                            <svg class="size-7 text-zinc-300 dark:text-zinc-700 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.069A1 1 0 0121 8.82v6.36a1 1 0 01-1.447.894L15 14M3 8a2 2 0 012-2h10a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V8z"/>
                            </svg>
                        </div>
                        <p class="text-sm text-zinc-400 dark:text-zinc-600">Your generated video will appear here</p>
                    </div>
                @endif
            </div>

            {{-- History ──────────────────────────────────────────────────── --}}
            <div class="flex-shrink-0 border-t border-zinc-200 dark:border-zinc-700 flex flex-col bg-white dark:bg-zinc-900" style="height: 260px">
                <div class="flex items-center justify-between px-5 py-3 border-b border-zinc-100 dark:border-zinc-800 flex-shrink-0">
                    <span class="text-xs font-medium text-zinc-500 uppercase tracking-widest">History</span>
                    <span class="text-xs text-zinc-400">{{ $history->count() }} total</span>
                </div>

                <div class="flex-1 overflow-y-auto divide-y divide-zinc-100 dark:divide-zinc-800">
                    @forelse($history as $item)
                    <div wire:key="hist-{{ $item->id }}"
                        @click="$wire.previewGeneration({{ $item->id }})"
                        class="flex items-center gap-3 px-5 py-2.5 cursor-pointer transition
                            {{ $previewGenerationId === $item->id
                                ? 'bg-violet-50 dark:bg-violet-500/10'
                                : 'hover:bg-zinc-50 dark:hover:bg-zinc-800' }}">

                        {{-- Status icon --}}
                        <div class="size-9 rounded-lg flex-shrink-0 flex items-center justify-center border
                            {{ match($item->status) {
                                'completed'  => 'bg-emerald-50 dark:bg-emerald-500/10 border-emerald-200 dark:border-emerald-600/20',
                                'processing' => 'bg-violet-50 dark:bg-violet-500/10 border-violet-200 dark:border-violet-600/20',
                                'pending'    => 'bg-amber-50 dark:bg-amber-500/10 border-amber-200 dark:border-amber-600/20',
                                default      => 'bg-red-50 dark:bg-red-500/10 border-red-200 dark:border-red-600/20',
                            } }}">
                            @if($item->isCompleted())
                                <svg class="size-4 text-emerald-500 dark:text-emerald-400 shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM9.555 7.168A1 1 0 008 8v4a1 1 0 001.555.832l3-2a1 1 0 000-1.664l-3-2z" clip-rule="evenodd"/>
                                </svg>
                            @elseif($item->isProcessing() || $item->isPending())
                                <svg class="size-4 text-violet-500 dark:text-violet-400 animate-spin shrink-0" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                                </svg>
                            @else
                                <svg class="size-4 text-red-500 dark:text-red-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            @endif
                        </div>

                        {{-- Info --}}
                        <div class="flex-1 min-w-0">
                            <p class="text-sm text-zinc-800 dark:text-zinc-200 truncate">{{ $item->display_title }}</p>
                            <p class="text-xs text-zinc-400 mt-0.5">{{ $item->created_at->diffForHumans() }} · {{ $item->duration_seconds }}s · {{ $item->aspect_ratio }}</p>
                        </div>

                        {{-- Badge + delete --}}
                        <div class="flex items-center gap-2 flex-shrink-0">
                            <span class="text-[10px] px-2 py-0.5 rounded-full font-medium border
                                {{ match($item->status) {
                                    'completed'  => 'bg-emerald-50 dark:bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-200 dark:border-emerald-600/20',
                                    'processing' => 'bg-violet-50 dark:bg-violet-500/10 text-violet-600 dark:text-violet-400 border-violet-200 dark:border-violet-600/20',
                                    'pending'    => 'bg-amber-50 dark:bg-amber-500/10 text-amber-600 dark:text-amber-400 border-amber-200 dark:border-amber-600/20',
                                    default      => 'bg-red-50 dark:bg-red-500/10 text-red-600 dark:text-red-400 border-red-200 dark:border-red-600/20',
                                } }}">{{ ucfirst($item->status) }}</span>

                            <button wire:click.stop="deleteGeneration({{ $item->id }})"
                                wire:confirm="Delete this generation?"
                                class="size-6 flex items-center justify-center rounded-lg text-zinc-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-500/10 transition">
                                <svg class="size-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                    @empty
                    <div class="flex flex-col items-center justify-center h-full py-6 text-center">
                        <p class="text-sm text-zinc-400">No generations yet</p>
                    </div>
                    @endforelse
                </div>
            </div>

        </div>{{-- /right panel --}}
    </div>

</div>
