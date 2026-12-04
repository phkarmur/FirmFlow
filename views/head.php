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
<?php // The version keeps browsers and the host's CDN from serving an older copy after an update.
$assetVersion = static fn (string $file): string => $http->url($file).'?v='.(@filemtime(dirname(__DIR__).'/public'.$file) ?: 1);
// app.css only @imports the theme files, and @import URLs carry no version, so link each one directly.
preg_match_all("~@import\\s+'\\./([^']+)';~", (string) @file_get_contents(dirname(__DIR__).'/public/assets/css/app.css'), $themeFiles); ?>
<?php foreach ($themeFiles[1] ?: [] as $themeFile): ?>
<link rel="stylesheet" href="<?= e($assetVersion('/assets/css/'.$themeFile)) ?>">
<?php endforeach; ?>
<?php if (!$themeFiles[1]): ?><link rel="stylesheet" href="<?= e($assetVersion('/assets/css/app.css')) ?>"><?php endif; ?>
<script type="module" src="<?= e($assetVersion('/assets/js/app.js')) ?>"></script>
