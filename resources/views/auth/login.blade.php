@extends('layouts.app')

@section('title', 'Enter Studio — ClipForge')

@section('body')
<div class="min-h-screen flex items-center justify-center px-4">
    <div class="w-full max-w-md">
        <div class="text-center mb-8 animate-fade-in">
            <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-[#161B27] border border-[#1E2535] mb-4 shadow-lg shadow-violet-500/10">
                <svg class="w-8 h-8 text-[#7C3AED]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="6" cy="6" r="3"/>
                    <circle cx="6" cy="18" r="3"/>
                    <path d="M8.5 8.5L18 18M8.5 15.5L14 10"/>
                    <path d="M17 3l1 2 2 1-2 1-1 2-1-2-2-1 2-1z" fill="#06B6D4" stroke="#06B6D4"/>
                </svg>
            </div>
            <h1 class="font-display text-3xl font-bold tracking-tight">ClipForge</h1>
            <p class="text-[#94A3B8] mt-2">Your private clipping studio</p>
        </div>

        <div class="bg-[#161B27] border border-[#1E2535] rounded-2xl p-8 shadow-xl animate-slide-up">
            <form method="POST" action="{{ route('login') }}" class="space-y-6">
                @csrf
                <div>
                    <label for="password" class="block text-sm font-medium text-[#94A3B8] mb-2">Studio password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        required
                        autofocus
                        class="w-full px-4 py-3 rounded-xl bg-[#0D0F14] border border-[#1E2535] text-white placeholder-[#64748B] focus:outline-none focus:border-[#7C3AED] focus:ring-2 focus:ring-[#7C3AED]/20 transition-all duration-200"
                        placeholder="Enter your password"
                    >
                    @error('password')
                        <p class="mt-2 text-sm text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                <button
                    type="submit"
                    class="w-full py-3 px-4 rounded-xl bg-[#7C3AED] hover:bg-[#6D28D9] text-white font-semibold transition-all duration-200 hover:scale-[1.02] active:scale-[0.98] shadow-lg shadow-violet-500/25"
                >
                    Enter Studio
                </button>
            </form>
        </div>
    </div>
</div>
@endsection
