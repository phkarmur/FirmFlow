<form class="settings-form" method="post" action="<?= e($http->url('/api/v1/clients/import_spreadsheet')) ?>"
    enctype="multipart/form-data" data-api-form data-import-results data-reset-on-close>
    <a href="<?= e($http->url('/api/v1/clients/download_template')) ?>">Download CSV template</a>
    <label for="client-import-file">CSV or Excel file
        <input id="client-import-file" name="file" type="file" accept=".csv,.xlsx,.xls" required>
    </label>
    <button type="submit">Import</button>
    <p role="status" data-form-status></p>
</form>
