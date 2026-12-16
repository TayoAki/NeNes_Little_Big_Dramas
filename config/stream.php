<?php

return [
    'library' => (string) env('BUNNY_STREAM_LIBRARY_ID', ''),
    'api' => env('BUNNY_STREAM_API_KEY'),
    'host' => env('BUNNY_STREAM_CDN_HOST'),
    'token' => env('BUNNY_STREAM_TOKEN_KEY'),
];
