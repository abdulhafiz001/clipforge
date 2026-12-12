<div
    class="bg-[#161B27] border border-[#1E2535] rounded-2xl overflow-hidden transition-all duration-500"
    :class="clip.status === 'ready' ? 'animate-slide-up opacity-100' : ''"
    x-data="clipCard(clip)"
>
    {{-- Rendering state --}}
    <div x-show="clip.status === 'rendering' || clip.status === 'pending'" class="p-6">
        <div class="flex gap-4 items-center">
            <div class="w-32 h-20 bg-[#1E2535] rounded-lg shimmer"></div>
            <div class="flex-1">
                <p class="font-medium text-[#94A3B8]">Clip <span x-text="clip.clip_number"></span></p>
                <p class="text-sm text-[#64748B] mt-1 shimmer-text">Creating your clip...</p>
                <div class="mt-3 h-1.5 bg-[#1E2535] rounded-full overflow-hidden">
                    <div class="h-full bg-[#7C3AED] rounded-full transition-all duration-500" :style="'width:' + (clip.render_progress || 10) + '%'"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- Failed state --}}
    <div x-show="clip.status === 'failed'" x-cloak class="p-6 bg-red-500/5 border-l-4 border-red-500">
        <p class="font-medium text-red-300">Clip <span x-text="clip.clip_number"></span> couldn't be created</p>
        <p class="text-sm text-red-200/60 mt-1">This clip failed to render. The others may still be available.</p>
    </div>

    {{-- Ready state --}}
    <div x-show="clip.status === 'ready'" x-cloak>
        <div class="p-5 flex gap-4">
            <div class="w-32 h-20 rounded-lg bg-[#0D0F14] overflow-hidden shrink-0 relative group cursor-pointer" @click="openPreview(clip)">
                <img x-show="clip.thumbnail" :src="clip.thumbnail" class="w-full h-full object-cover" alt="">
                <div x-show="!clip.thumbnail" class="w-full h-full flex items-center justify-center">
                    <svg class="w-8 h-8 text-[#7C3AED]/40" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                </div>
                <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                    <svg class="w-8 h-8 text-white" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                </div>
            </div>
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-2 text-sm text-[#94A3B8]">
                    <span>Clip <span x-text="clip.clip_number"></span></span>
                    <span>·</span>
                    <span x-text="formatDuration(clip.duration)"></span>
                </div>
                <h3 class="font-medium mt-1 truncate" x-text="clip.title"></h3>
                <p x-show="clip.why_this_clip" class="text-sm text-[#06B6D4]/80 mt-2 flex items-start gap-1.5">
                    <span class="text-[#06B6D4]">★</span>
                    <span x-text="clip.why_this_clip"></span>
                </p>
            </div>
        </div>

        <div class="px-5 pb-4 border-t border-[#1E2535] pt-4">
            <p class="text-xs text-[#94A3B8] mb-2">Caption style</p>
            <div class="flex flex-wrap gap-2">
                <template x-for="style in captionStyles" :key="style.value">
                    <button
                        @click="selectedStyle = style.value"
                        class="px-3 py-1.5 rounded-full text-xs font-medium border transition-all duration-200"
                        :class="selectedStyle === style.value
                            ? 'bg-[#7C3AED]/20 border-[#7C3AED] text-[#7C3AED]'
                            : 'bg-[#0D0F14] border-[#1E2535] text-[#94A3B8] hover:border-[#06B6D4]/50'"
                        x-text="style.label"
                    ></button>
                </template>
            </div>
            <button
                x-show="selectedStyle !== 'none'"
                @click="applyCaptions(clip)"
                :disabled="applyingCaptions"
                class="mt-3 px-4 py-2 rounded-xl text-sm font-medium bg-[#06B6D4]/20 text-[#06B6D4] border border-[#06B6D4]/30 hover:bg-[#06B6D4]/30 transition-all disabled:opacity-50"
            >
                <span x-show="!applyingCaptions">Apply captions</span>
                <span x-show="applyingCaptions">Adding captions...</span>
            </button>
        </div>

        <div class="px-5 pb-5 space-y-4 border-t border-[#1E2535] pt-4">
            <div>
                <label class="flex items-center gap-2 text-xs text-[#94A3B8] mb-1.5">
                    Social caption
                    <span class="px-1.5 py-0.5 rounded bg-[#06B6D4]/20 text-[#06B6D4] text-[10px] font-medium">AI</span>
                </label>
                <textarea
                    x-model="clip.social_caption"
                    @input="debouncedSave(clip)"
                    rows="2"
                    class="w-full px-3 py-2 rounded-xl bg-[#0D0F14] border border-[#1E2535] text-sm focus:outline-none focus:border-[#7C3AED]/50 transition-colors resize-none"
                ></textarea>
            </div>
            <div>
                <label class="flex items-center gap-2 text-xs text-[#94A3B8] mb-1.5">
                    Description
                    <span class="px-1.5 py-0.5 rounded bg-[#06B6D4]/20 text-[#06B6D4] text-[10px] font-medium">AI</span>
                </label>
                <textarea
                    x-model="clip.social_description"
                    @input="debouncedSave(clip)"
                    rows="3"
                    class="w-full px-3 py-2 rounded-xl bg-[#0D0F14] border border-[#1E2535] text-sm focus:outline-none focus:border-[#7C3AED]/50 transition-colors resize-none"
                ></textarea>
            </div>
            <div>
                <label class="flex items-center gap-2 text-xs text-[#94A3B8] mb-1.5">
                    Hashtags
                    <span class="px-1.5 py-0.5 rounded bg-[#06B6D4]/20 text-[#06B6D4] text-[10px] font-medium">AI</span>
                </label>
                <input
                    type="text"
                    x-model="clip.hashtags"
                    @input="debouncedSave(clip)"
                    class="w-full px-3 py-2 rounded-xl bg-[#0D0F14] border border-[#1E2535] text-sm focus:outline-none focus:border-[#7C3AED]/50 transition-colors"
                >
            </div>
        </div>

        <div class="px-5 pb-5 flex items-center gap-3">
            <button
                @click="openPreview(clip)"
                class="flex-1 py-2.5 rounded-xl border border-[#1E2535] hover:border-[#7C3AED]/50 text-sm font-medium transition-all hover:bg-[#7C3AED]/5"
            >
                Preview
            </button>
            <a
                :href="'/clips/' + clip.id + '/download'"
                class="flex-1 py-2.5 rounded-xl bg-[#7C3AED] hover:bg-[#6D28D9] text-white text-sm font-medium text-center transition-all hover:scale-[1.02] active:scale-[0.98]"
            >
                Download
            </a>
        </div>
    </div>
</div>
