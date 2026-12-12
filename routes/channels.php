<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('video.{videoId}', function () {
    return session('authenticated') === true;
});

Broadcast::channel('clip.{clipId}', function () {
    return session('authenticated') === true;
});
