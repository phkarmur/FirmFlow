<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e($http->token()) ?>">
<title><?= e($title) ?> · FirmFlow</title>
<style>
    :root {
        --theme-primary: #059669;
        --theme-secondary: #0f172a;
    }
</style>
<link rel="stylesheet" href="<?= e($http->url('/assets/css/app.css')) ?>">
<script type="module" src="<?= e($http->url('/assets/js/app.js')) ?>"></script>
