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

<header class="border-b border-[#1E2535] bg-[#0D0F14]/80 backdrop-blur-md sticky top-0 z-50">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-3 group">
            <div class="w-9 h-9 rounded-lg bg-[#161B27] border border-[#1E2535] flex items-center justify-center group-hover:border-[#7C3AED]/50 transition-colors">
                <svg class="w-5 h-5 text-[#7C3AED]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/>
                    <path d="M8.5 8.5L18 18M8.5 15.5L14 10"/>
                </svg>
            </div>
            <span class="font-display font-bold text-lg">ClipForge</span>
        </a>

        <nav class="flex items-center gap-4">
            <a href="{{ route('videos.index') }}" class="text-sm text-[#94A3B8] hover:text-white transition-colors {{ request()->routeIs('videos.*') && !request()->routeIs('dashboard') ? 'text-[#06B6D4]' : '' }}">
                My Videos
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="w-8 h-8 rounded-full bg-[#161B27] border border-[#1E2535] flex items-center justify-center text-[#94A3B8] hover:border-[#06B6D4]/50 hover:text-[#06B6D4] transition-all">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                </button>
            </form>
        </nav>
    </div>
</header>
