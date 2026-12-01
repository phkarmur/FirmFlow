<form action="{{ $batch ? route('api.bulk.batches.update', $batch->id) : route('api.bulk.batches.store') }}"
      method="post" class="batch-editor" data-api-form data-workbench-close data-redirect="{{ route('batches.index') }}"
      @if($batch) data-method="PATCH" @endif>
    @include('admin.batches.form')
    <p role="status" data-form-status></p>
    <div class="team-dialog-actions"><x-button type="button" data-close-dialog data-return-url="{{ route('batches.index') }}">Cancel</x-button><x-button>Save</x-button></div>
</form>
