import { create, registerPlugin } from 'filepond';
import FilePondPluginFileValidateType from 'filepond-plugin-file-validate-type';
import FilePondPluginFileValidateSize from 'filepond-plugin-file-validate-size';

registerPlugin(
    FilePondPluginFileValidateType,
    FilePondPluginFileValidateSize,
);

const MAX_UPLOAD_BYTES = 2 * 1024 * 1024 * 1024;

function responseBody(response) {
    if (typeof response === 'string') {
        return response;
    }

    if (response && typeof response.response === 'string') {
        return response.response;
    }

    if (response && typeof response.responseText === 'string') {
        return response.responseText;
    }

    return '';
}

function handleUploadComplete(body) {
    if (! body) {
        return body;
    }

    console.log('[ClipForge] Upload response body', body);

    try {
        const data = JSON.parse(body);

        if (data.redirect) {
            showUploadStatus('Upload complete! Starting on your clips...', 100);
            setTimeout(() => {
                window.location.href = data.redirect;
            }, 600);
        }

        return String(data.id ?? body);
    } catch {
        return body.trim();
    }
}

function showUploadStatus(message, progress = null) {
    window.dispatchEvent(new CustomEvent('clipforge-upload-status', {
        detail: { message, progress, active: progress !== null && progress < 100 },
    }));
}

function initUpload() {
    const input = document.querySelector('#video-input');

    if (! input || input.closest('.filepond--root')) {
        return;
    }

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;

    console.log('[ClipForge] Initializing FilePond upload');

    const pond = create(input, {
        server: {
            process: {
                url: '/videos/upload',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf },
                withCredentials: true,
                onload: (response, method) => {
                    if (method === 'HEAD') {
                        return response?.getResponseHeader?.('Upload-Offset');
                    }

                    return handleUploadComplete(responseBody(response));
                },
                onerror: (response) => {
                    console.error('[ClipForge] Upload process error', response);
                    showUploadStatus('Upload failed. Please try again.', null);
                    return response;
                },
            },
            patch: {
                url: '/videos/upload/',
                headers: { 'X-CSRF-TOKEN': csrf },
                withCredentials: true,
                onload: (response) => {
                    return handleUploadComplete(responseBody(response));
                },
                onerror: (response) => {
                    console.error('[ClipForge] Upload patch error', response);
                    showUploadStatus('Upload failed. Please try again.', null);
                    return response;
                },
            },
            revert: {
                url: '/videos/revert',
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrf },
                withCredentials: true,
            },
        },
        chunkUploads: true,
        chunkSize: 5000000,
        allowMultiple: false,
        acceptedFileTypes: ['video/mp4', 'video/quicktime', 'video/x-matroska', 'video/avi', 'video/x-msvideo'],
        maxFileSize: MAX_UPLOAD_BYTES,
        labelIdle: 'Drop your video here or <span class="filepond--label-action">Browse</span>',
        credits: false,
    });

    pond.on('addfile', () => {
        showUploadStatus('Uploading your video...', 0);
    });

    pond.on('processfileprogress', (file, progress) => {
        const percent = Math.round(progress * 100);
        showUploadStatus(`Uploading your video... ${percent}%`, percent);
    });

    pond.on('processfile', (error) => {
        if (error) {
            showUploadStatus('Upload failed. Please try again.', null);
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initUpload);
} else {
    initUpload();
}
