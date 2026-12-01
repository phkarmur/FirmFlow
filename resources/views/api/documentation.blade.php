<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>FirmFlow API documentation</title>
    @vite($renderer === 'swagger' ? 'resources/js/swagger.js' : 'resources/js/redoc.js')
</head>
<body>
    <main id="api-reference" data-schema="{{ route('api.schema', [], false) }}/"></main>
    <noscript><a href="{{ route('api.schema') }}">Download the FirmFlow OpenAPI schema</a></noscript>
</body>
</html>
