@extends('layouts.app')

@section('title', 'ClipForge — Upload')

@section('body')
@php
    $statusColors = [
        'uploaded' => 'bg-slate-500/20 text-slate-300',
        'transcribing' => 'bg-blue-500/20 text-blue-300 animate-pulse',
        'analyzing' => 'bg-violet-500/20 text-violet-300 animate-pulse',
        'clipping' => 'bg-cyan-500/20 text-cyan-300 animate-pulse',
        'ready' => 'bg-emerald-500/20 text-emerald-300',
        'failed' => 'bg-red-500/20 text-red-300',
    ];
    $statusLabels = [
        'uploaded' => 'Uploaded',
        'transcribing' => 'Transcribing',
        'analyzing' => 'Analyzing',
        'clipping' => 'Clipping',
        'ready' => 'Ready',
        'failed' => 'Failed',
    ];
@endphp
@include('partials.header')

<main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10" x-data="{ uploadMessage: null, uploadProgress: null, uploadActive: false }" x-init="window.addEventListener('clipforge-upload-status', e => { uploadMessage = e.detail.message; uploadProgress = e.detail.progress; uploadActive = e.detail.active ?? false; })">
    <div class="text-center mb-10 animate-fade-in">
        <h1 class="font-display text-4xl font-bold mb-3">Turn long videos into clips</h1>
        <p class="text-[#94A3B8] text-lg">Drop your video and we'll find the best moments for you</p>
    </div>

    <div class="max-w-2xl mx-auto mb-16">
        <div
            x-show="uploadMessage"
            x-cloak
            x-transition
            class="mb-4 rounded-xl border border-[#7C3AED]/30 bg-[#7C3AED]/10 px-4 py-3 text-sm text-[#F8FAFC]"
        >
            <p x-text="uploadMessage"></p>
            <div x-show="uploadProgress !== null" class="mt-3 h-1.5 rounded-full bg-[#1E2535] overflow-hidden">
                <div class="h-full bg-[#7C3AED] transition-all duration-300" :style="'width:' + uploadProgress + '%'"></div>
            </div>
        </div>

        <div class="bg-[#161B27] border-2 border-dashed border-[#1E2535] hover:border-[#7C3AED]/40 rounded-2xl p-8 transition-all duration-300 upload-zone">
            <div class="flex flex-wrap justify-center gap-2 mb-4">
                <span class="px-3 py-1 rounded-full text-xs bg-[#0D0F14] border border-[#1E2535] text-[#94A3B8]">MP4 · MOV · MKV · AVI</span>
                <span class="px-3 py-1 rounded-full text-xs bg-[#0D0F14] border border-[#1E2535] text-[#06B6D4]">Up to 2GB</span>
            </div>
            <input type="file" id="video-input" name="filepond">
        </div>
    </div>

    @if($videos->count())
    <section>
        <div class="flex items-center justify-between mb-6">
            <h2 class="font-display text-xl font-semibold">Recent videos</h2>
            <a href="{{ route('videos.index') }}" class="text-sm text-[#06B6D4] hover:text-[#22D3EE] transition-colors">View all →</a>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @foreach($videos as $video)
            <a href="{{ route('videos.show', $video) }}" class="group bg-[#161B27] border border-[#1E2535] rounded-xl overflow-hidden hover:border-[#7C3AED]/40 transition-all duration-300 hover:-translate-y-1">
                <div class="aspect-video bg-[#0D0F14] flex items-center justify-center relative overflow-hidden">
                    <svg class="w-12 h-12 text-[#1E2535] group-hover:text-[#7C3AED]/30 transition-colors" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                    <span class="absolute top-3 right-3 px-2 py-1 rounded-full text-xs font-medium {{ $statusColors[$video->status] ?? 'bg-slate-500/20 text-slate-300' }}">
                        {{ $statusLabels[$video->status] ?? ucfirst($video->status) }}
                    </span>
                </div>
                <div class="p-4">
                    <h3 class="font-medium truncate group-hover:text-[#7C3AED] transition-colors">{{ $video->original_filename }}</h3>
                    <div class="flex items-center gap-3 mt-2 text-sm text-[#94A3B8]">
                        <span>{{ gmdate($video->duration_seconds >= 3600 ? 'H:i:s' : 'i:s', $video->duration_seconds) }}</span>
                        <span>·</span>
                        <span>{{ $video->clips_count }} clips</span>
                        <span>·</span>
                        <span>{{ $video->created_at->diffForHumans() }}</span>
                    </div>
                </div>
            </a>
            @endforeach
        </div>
    </section>
    @endif
</main>
@endsection

@push('scripts')
    @vite(['resources/js/upload.js'])
@endpush
