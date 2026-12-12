import './bootstrap';
import Alpine from 'alpinejs';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST,
    wsPort: import.meta.env.VITE_REVERB_PORT ?? 8080,
    wssPort: import.meta.env.VITE_REVERB_PORT ?? 8080,
    forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'http') === 'https',
    enabledTransports: ['ws', 'wss'],
});

window.videoProcessor = function (config) {
    return {
        videoId: config.videoId,
        status: config.initialStatus,
        progress: config.initialProgress,
        message: config.initialMessage,
        clips: config.initialClips || [],
        errorMessage: config.errorMessage,
        streamUrl: config.streamUrl,
        previewOpen: false,
        previewTitle: '',
        steps: [
            { key: 'uploaded', label: 'Uploaded' },
            { key: 'transcribing', label: 'Transcribing' },
            { key: 'analyzing', label: 'Analyzing' },
            { key: 'clipping', label: 'Clipping' },
            { key: 'ready', label: 'Ready' },
        ],
        stepOrder: ['uploaded', 'transcribing', 'analyzing', 'clipping', 'ready'],

        init() {
            console.log('[ClipForge] Video processor initialized', { videoId: this.videoId, status: this.status });

            window.addEventListener('clip-preview', (e) => this.openPreview(e.detail));

            this.listenForUpdates();
            this.clips.forEach(clip => this.listenForClip(clip));

            if (this.status === 'ready' && !this.allClipsSettled()) {
                this.syncClipsFromServer();
            }

            if (this.status !== 'failed') {
                this.startPolling();
            }
        },

        listenForUpdates() {
            window.Echo.channel(`video.${this.videoId}`)
                .listen('.VideoProgress', (data) => {
                    console.log('[ClipForge] Video progress', data);
                    this.status = data.status;
                    this.progress = data.progress;
                    this.message = data.message;

                    if (data.status === 'failed') {
                        this.errorMessage = data.message;
                    }

                    if (data.clips?.length) {
                        this.mergeClips(data.clips);
                    }
                });
        },

        startPolling() {
            const poll = async () => {
                if (this.status === 'failed') {
                    return;
                }

                if (this.status === 'ready' && this.allClipsSettled()) {
                    return;
                }

                try {
                    const response = await window.axios.get(`/videos/${this.videoId}/clips`);
                    const data = response.data;
                    this.status = data.status;
                    this.progress = data.progress;
                    this.message = data.message;
                    this.errorMessage = data.error_message;

                    if (data.clips?.length) {
                        this.mergeClips(data.clips);
                    }
                } catch (e) {
                    console.error('[ClipForge] Poll failed', e);
                }

                setTimeout(poll, 3000);
            };

            setTimeout(poll, 2000);
        },

        mergeClips(incoming) {
            incoming.forEach(incomingClip => {
                const index = this.clips.findIndex(c => c.id === incomingClip.id);

                if (index >= 0) {
                    Object.assign(this.clips[index], incomingClip);
                } else {
                    this.clips.push(incomingClip);
                    this.listenForClip(incomingClip);
                }
            });

            this.clips.sort((a, b) => a.clip_number - b.clip_number);
        },

        allClipsSettled() {
            if (this.clips.length === 0) {
                return false;
            }

            return this.clips.every(c => c.status === 'ready' || c.status === 'failed');
        },

        async syncClipsFromServer() {
            try {
                const response = await window.axios.get(`/videos/${this.videoId}/clips`);
                const data = response.data;

                this.status = data.status;
                this.progress = data.progress;
                this.message = data.message;
                this.errorMessage = data.error_message;

                if (data.clips?.length) {
                    this.mergeClips(data.clips);
                }
            } catch (e) {
                console.error('[ClipForge] Sync failed', e);
            }
        },

        listenForClip(clip) {
            window.Echo.channel(`clip.${clip.id}`)
                .listen('.ClipReady', (data) => {
                    console.log('[ClipForge] Clip update', data);
                    const index = this.clips.findIndex(c => c.id === data.clip_id);

                    if (index >= 0) {
                        Object.assign(this.clips[index], data, { status: data.status });
                    }
                });
        },

        stepIndex(key) {
            return this.stepOrder.indexOf(key);
        },

        currentStepIndex() {
            if (this.status === 'failed') return -1;
            const idx = this.stepOrder.indexOf(this.status);
            return idx >= 0 ? idx : this.stepOrder.indexOf('ready');
        },

        stepClass(key) {
            const current = this.currentStepIndex();
            const step = this.stepIndex(key);

            if (this.status === 'failed') {
                return 'border-red-500/50 text-red-400 bg-red-500/10';
            }

            if (step < current) {
                return 'border-emerald-500 bg-emerald-500/20 text-emerald-400';
            }

            if (step === current) {
                return 'border-[#7C3AED] bg-[#7C3AED]/20 text-[#7C3AED] animate-pulse';
            }

            return 'border-[#1E2535] text-[#64748B] bg-[#0D0F14]';
        },

        stepIcon(key) {
            const current = this.currentStepIndex();
            const step = this.stepIndex(key);

            if (step < current) return '✓';
            if (step === current) return '●';
            return '';
        },

        openPreview(clip) {
            this.previewTitle = clip.title;
            this.previewOpen = true;
            this.$nextTick(() => {
                const player = this.$refs.previewPlayer;
                player.src = `/clips/${clip.id}/stream`;
                player.play();
            });
        },

        formatDuration(seconds) {
            const s = Math.round(seconds || 0);
            const m = Math.floor(s / 60);
            const r = s % 60;
            return `${m}:${String(r).padStart(2, '0')}`;
        },
    };
};

window.clipCard = function (clip) {
    return {
        clip,
        selectedStyle: clip.caption_style || 'none',
        applyingCaptions: false,
        saveTimeout: null,
        captionStyles: [
            { value: 'none', label: 'None' },
            { value: 'word-highlight', label: 'Word HL' },
            { value: 'full-sentence', label: 'Sentence' },
            { value: 'animated-popup', label: 'Popup' },
        ],

        debouncedSave(clip) {
            clearTimeout(this.saveTimeout);
            this.saveTimeout = setTimeout(() => this.saveClip(clip), 1000);
        },

        async saveClip(clip) {
            try {
                await window.axios.patch(`/clips/${clip.id}`, {
                    social_caption: clip.social_caption,
                    social_description: clip.social_description,
                    hashtags: clip.hashtags,
                });
                console.log('[ClipForge] Clip saved', clip.id);
            } catch (e) {
                console.error('[ClipForge] Save failed', e);
            }
        },

        async applyCaptions(clip) {
            this.applyingCaptions = true;

            try {
                await window.axios.post(`/clips/${clip.id}/caption`, {
                    caption_style: this.selectedStyle,
                });
                clip.status = 'rendering';
                clip.caption_style = this.selectedStyle;
            } catch (e) {
                console.error('[ClipForge] Caption apply failed', e);
            } finally {
                this.applyingCaptions = false;
            }
        },

        formatDuration(seconds) {
            const s = Math.round(seconds || 0);
            const m = Math.floor(s / 60);
            const r = s % 60;
            return `${m}:${String(r).padStart(2, '0')}`;
        },

        openPreview(clip) {
            window.dispatchEvent(new CustomEvent('clip-preview', { detail: clip }));
        },
    };
};

Alpine.data('videoProcessor', window.videoProcessor);
Alpine.data('clipCard', window.clipCard);

window.Alpine = Alpine;
Alpine.start();
