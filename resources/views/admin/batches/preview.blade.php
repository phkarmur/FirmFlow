<form action="{{ route('api.bulk.preview', $batch->id) }}" method="post" class="batch-preview-form" data-api-form data-batch-preview>
    <x-forms.select label="Period" name="period_id" required>
        <option value="">Select period</option>
        @foreach ($periods as $period)<option value="{{ $period->id }}" @selected($suggested?->id === $period->id)>{{ $period->label }}</option>@endforeach
    </x-forms.select>
    <x-button>Preview</x-button>
    <p role="status" data-form-status></p>
</form>
<section data-batch-result hidden>
    <p class="batch-warning" data-batch-count role="status"></p>
    <div class="batch-results-table">
        <x-theme::table>
            <thead><tr><th scope="col">Client</th><th scope="col">Outcome</th><th scope="col">Details</th></tr></thead>
            <tbody></tbody>
        </x-theme::table>
    </div>
    <form action="{{ route('api.bulk.commit', $batch->id) }}" method="post" data-api-form data-workbench-close data-batch-commit>
        <input type="hidden" name="run_id">
        <p role="status" data-form-status></p>
        <div class="team-dialog-actions"><x-button type="button" data-close-dialog>Cancel</x-button><x-button data-batch-create disabled>Create tasks</x-button></div>
    </form>
</section>
