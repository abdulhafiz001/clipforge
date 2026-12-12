@extends('layouts.app')

@section('title', 'My Videos — ClipForge')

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

<main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
    <div class="flex items-center justify-between mb-8">
        <div>
            <h1 class="font-display text-3xl font-bold">My Videos</h1>
            <p class="text-[#94A3B8] mt-1">All your uploaded videos and clips</p>
        </div>
        <a href="{{ route('dashboard') }}" class="px-4 py-2 rounded-xl bg-[#7C3AED] hover:bg-[#6D28D9] text-white text-sm font-medium transition-all hover:scale-[1.02] active:scale-[0.98]">
            Upload new
        </a>
    </div>

    @if(session('success'))
        <div class="mb-6 p-4 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 text-sm">{{ session('success') }}</div>
    @endif

    <div class="bg-[#161B27] border border-[#1E2535] rounded-2xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead>
                    <tr class="border-b border-[#1E2535] text-sm text-[#94A3B8]">
                        <th class="px-6 py-4 font-medium">Video</th>
                        <th class="px-6 py-4 font-medium">Duration</th>
                        <th class="px-6 py-4 font-medium">Clips</th>
                        <th class="px-6 py-4 font-medium">Status</th>
                        <th class="px-6 py-4 font-medium">Date</th>
                        <th class="px-6 py-4 font-medium text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#1E2535]">
                    @forelse($videos as $video)
                    <tr class="hover:bg-[#0D0F14]/50 transition-colors group">
                        <td class="px-6 py-4">
                            <a href="{{ route('videos.show', $video) }}" class="flex items-center gap-3">
                                <div class="w-16 h-10 rounded-lg bg-[#0D0F14] flex items-center justify-center shrink-0">
                                    <svg class="w-5 h-5 text-[#7C3AED]/50" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                </div>
                                <span class="font-medium truncate max-w-[200px] group-hover:text-[#7C3AED] transition-colors">{{ $video->original_filename }}</span>
                            </a>
                        </td>
                        <td class="px-6 py-4 text-[#94A3B8] text-sm">{{ gmdate($video->duration_seconds >= 3600 ? 'H:i:s' : 'i:s', $video->duration_seconds) }}</td>
                        <td class="px-6 py-4 text-[#94A3B8] text-sm">{{ $video->clips_count }}</td>
                        <td class="px-6 py-4">
                            <span class="px-2.5 py-1 rounded-full text-xs font-medium {{ $statusColors[$video->status] ?? 'bg-slate-500/20 text-slate-300' }}">
                                {{ $statusLabels[$video->status] ?? ucfirst($video->status) }}
                            </span>
                        </td>
                        <td class="px-6 py-4 text-[#94A3B8] text-sm">{{ $video->created_at->format('M j, Y') }}</td>
                        <td class="px-6 py-4 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <a href="{{ route('videos.show', $video) }}" class="px-3 py-1.5 rounded-lg text-sm text-[#06B6D4] hover:bg-[#06B6D4]/10 transition-colors">View</a>
                                <form method="POST" action="{{ route('videos.destroy', $video) }}" onsubmit="return confirm('Delete this video and all its clips?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-3 py-1.5 rounded-lg text-sm text-red-400 hover:bg-red-500/10 transition-colors">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-6 py-16 text-center text-[#94A3B8]">
                            No videos yet. <a href="{{ route('dashboard') }}" class="text-[#7C3AED] hover:underline">Upload your first video</a>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($videos->hasPages())
    <div class="mt-6">{{ $videos->links() }}</div>
    @endif
</main>
@endsection
