# VEO Studio — Setup Guide

## 1. Add your Gemini API key

Open `.env` and add:

```env
GEMINI_API_KEY=your_key_here
```

Get a key at https://aistudio.google.com/app/apikey

---

## 2. Run migrations

```bash
php artisan migrate
```

---

## 3. Create the public storage symlink

```bash
php artisan storage:link
```

This makes uploaded images and generated videos accessible at `/storage/...`.

---

## 4. Start the queue worker

Video generation is async. Run the queue worker in a separate terminal:

```bash
php artisan queue:work
```

For production, use Supervisor or Laravel Horizon.

---

## 5. Visit the studio

Navigate to `/studio` while logged in.

---

## Architecture Overview

```
User submits prompt + images
        │
        ▼
VideoGenerator (Livewire)
  → creates VideoGeneration record (status: pending)
  → attaches GenerationImage records
  → dispatches GenerateVideoJob
        │
        ▼
GenerateVideoJob (async queue)
  → calls GeminiVeoService::generateVideo()   → Gemini API submit
  → marks record status: processing
  → polls GeminiVeoService::pollOperation()   → every 15s
  → when done: downloads video, stores to /storage/videos/
  → marks record status: completed
        │
        ▼
Livewire front-end
  → polls wire event every 5s
  → updates preview panel automatically
```

## File Structure

```
app/
  Jobs/GenerateVideoJob.php          — async video generation job
  Livewire/VideoGenerator.php        — main Livewire component
  Models/VideoGeneration.php         — generation record model
  Models/GenerationImage.php         — reference image model
  Services/GeminiVeoService.php      — Gemini VEO API client

database/migrations/
  ..._create_video_generations_table.php
  ..._create_generation_images_table.php

resources/views/livewire/
  video-generator.blade.php          — dark cinematic UI

config/gemini.php                    — Gemini config
```
