<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e($http->token()) ?>">
    <title>FirmFlow API documentation</title>
    <link rel="stylesheet" href="<?= e($http->url('/assets/css/api-reference.css')) ?>">
    <script type="module" src="<?= e($http->url('/assets/js/api-reference.js')) ?>"></script>
</head>
<body>
    <main id="api-reference" data-schema="<?= e($http->url('/api/schema')) ?>">
        <h1>FirmFlow API reference</h1>
        <a href="<?= e($http->url('/api/schema')) ?>" download="firmflow-openapi.json">Download OpenAPI schema</a>
        <p><a href="<?= e($http->url('/login')) ?>">Sign in to FirmFlow</a> to try endpoints that require an account.</p>
        <label for="api-filter">Filter endpoints</label>
        <input type="search" id="api-filter" placeholder="Method or path" disabled>
        <p id="api-status" role="status"></p>
        <div id="api-endpoints"></div>
        <noscript>Enable JavaScript to browse and try requests.</noscript>
    </main>
</body>
</html>
