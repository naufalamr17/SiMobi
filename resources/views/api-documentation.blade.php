<!doctype html>
<html lang="en"><head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <title>SiMobi API</title>
    @vite('resources/js/documentation.js')
</head><body><main id="swagger" data-schema="{{ route('api.schema') }}"></main></body></html>
