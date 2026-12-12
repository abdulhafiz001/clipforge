@extends('layouts.app')

@section('title', $video->original_filename . ' — ClipForge')

@section('body')
@include('partials.header')

<main
    class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8"
    x-data="videoProcessor({
        videoId: {{ $video->id }},
        initialStatus: @js($video->status),
        initialProgress: {{ match($video->status) {
            'uploaded' => 5,
            'transcribing' => 25,
            'analyzing' => 50,
            'clipping' => 75,
            'ready' => 100,
            'failed' => 0,
            default => 0,
        } }},
        initialMessage: @js(match($video->status) {
            'uploaded' => 'Getting started...',
            'transcribing' => 'Listening to your video...',
            'analyzing' => 'Finding the best moments...',
            'clipping' => 'Creating your clips...',
            'ready' => $video->clips()->where('status', 'ready')->count() >= $video->clips()->count() && $video->clips()->count() > 0
                ? 'All clips are ready!'
                : 'Almost there...',
            'failed' => \App\Support\UserFacingErrors::map($video->error_message ?? ''),
            default => 'Processing...',
        }),
        initialClips: @js($clipsJson),
        errorMessage: @js($video->error_message),
        streamUrl: @js(route('videos.stream', $video)),
    })"
    x-init="init()"
>
    <div class="mb-6">
        <a href="{{ route('dashboard') }}" class="text-sm text-[#94A3B8] hover:text-[#06B6D4] transition-colors inline-flex items-center gap-1">
            ← Back to upload
        </a>
        <h1 class="font-display text-2xl font-bold mt-2 truncate">{{ $video->original_filename }}</h1>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
        {{-- Left: Video + Progress --}}
        <div class="space-y-6">
            <div class="bg-[#161B27] border border-[#1E2535] rounded-2xl overflow-hidden">
                <video
                    class="w-full aspect-video bg-black"
                    controls
                    preload="metadata"
                    :src="streamUrl"
                ></video>
            </div>

            <div class="bg-[#161B27] border border-[#1E2535] rounded-2xl p-6">
                <div class="flex items-center gap-6">
                    <div class="relative w-24 h-24 shrink-0">
                        <svg class="w-24 h-24 -rotate-90" viewBox="0 0 100 100">
                            <circle cx="50" cy="50" r="42" fill="none" stroke="#1E2535" stroke-width="8"/>
                            <circle cx="50" cy="50" r="42" fill="none" stroke="#7C3AED" stroke-width="8"
                                stroke-linecap="round"
                                :stroke-dasharray="264"
                                :stroke-dashoffset="264 - (264 * progress / 100)"
                                class="transition-all duration-700 ease-out"
                            />
                        </svg>
                        <span class="absolute inset-0 flex items-center justify-center font-display font-bold text-lg" x-text="progress + '%'"></span>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-[#94A3B8] text-sm mb-1">Status</p>
                        <p class="font-medium text-lg" x-text="message"></p>
                    </div>
                </div>

                <div class="mt-6 flex flex-wrap items-center gap-2 text-xs">
                    <template x-for="(step, index) in steps" :key="step.key">
                        <div class="flex items-center gap-2">
                            <span
                                class="w-6 h-6 rounded-full flex items-center justify-center border transition-all duration-300"
                                :class="stepClass(step.key)"
                                x-text="stepIcon(step.key)"
                            ></span>
                            <span class="text-[#94A3B8]" :class="status === step.key ? 'text-white font-medium' : ''" x-text="step.label"></span>
                            <span x-show="index < steps.length - 1" class="text-[#1E2535] mx-1">→</span>
                        </div>
                    </template>
                </div>
            </div>

            <div x-show="status === 'failed'" x-cloak class="bg-red-500/10 border border-red-500/30 rounded-2xl p-6">
                <p class="text-red-300 font-medium mb-2">We couldn't finish this one</p>
                <p class="text-red-200/70 text-sm mb-4" x-text="errorMessage || message"></p>
                <form method="POST" action="{{ route('videos.retry', $video) }}">
                    @csrf
                    <button type="submit" class="px-4 py-2 rounded-xl bg-red-500/20 hover:bg-red-500/30 text-red-300 text-sm font-medium transition-colors">
                        Try again
                    </button>
                </form>
            </div>
        </div>

        {{-- Right: Clips --}}
        <div>
            <div class="flex items-center gap-3 mb-6">
                <h2 class="font-display text-xl font-semibold">AI-Generated Clips</h2>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-medium bg-[#06B6D4]/20 text-[#06B6D4] border border-[#06B6D4]/30" x-text="clips.length + ' clips'"></span>
            </div>

            <div x-show="clips.length === 0 && !['ready','failed'].includes(status)" class="space-y-4">
                <template x-for="i in 3" :key="i">
                    <div class="bg-[#161B27] border border-[#1E2535] rounded-2xl p-6 animate-pulse">
                        <div class="flex gap-4">
                            <div class="w-32 h-20 bg-[#1E2535] rounded-lg"></div>
                            <div class="flex-1 space-y-3">
                                <div class="h-4 bg-[#1E2535] rounded w-3/4"></div>
                                <div class="h-3 bg-[#1E2535] rounded w-1/2"></div>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            <div class="space-y-5">
                <template x-for="clip in clips" :key="clip.id + '-' + clip.status + '-' + (clip.render_progress || 0)">
                    @include('components.clip-card')
                </template>
            </div>

            <div x-show="status === 'ready' && clips.length === 0" x-cloak class="text-center py-12 text-[#94A3B8]">
                No strong clip moments were found in this video.
            </div>
        </div>
    </div>

    {{-- Preview Modal --}}
    <div
        x-show="previewOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm"
        @keydown.escape.window="previewOpen = false"
    >
        <div class="bg-[#161B27] border border-[#1E2535] rounded-2xl overflow-hidden max-w-3xl w-full shadow-2xl" @click.outside="previewOpen = false">
            <div class="flex items-center justify-between p-4 border-b border-[#1E2535]">
                <h3 class="font-medium" x-text="previewTitle"></h3>
                <button @click="previewOpen = false" class="text-[#94A3B8] hover:text-white transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <video x-ref="previewPlayer" class="w-full aspect-video bg-black" controls></video>
        </div>
    </div>
</main>
@endsection
