<p>Client <strong>{{ $client->name }}</strong> ({{ $client->pan_masked ?: 'PAN unavailable' }})</p>
<p class="workbench-warning">The firm security audit log records your identity, reason, and the time when you reveal a PAN.</p>
<form class="settings-form" action="{{ route('api.clients.revealPan', $client->id) }}" method="post" data-api-form data-pan-reveal>
    <div class="workbench-actions" aria-label="Audit reason presets">
        @foreach (['ITR E-Filing & Verification', 'ROC / MCA Annual Compliance', 'GST Notice / Scrutiny Response', 'Form 15CA/CB Certification', 'Bank Credit Facility / Loan Dossier', 'Faceless Assessment Submission'] as $reason)
            <button type="button" class="secondary-link" data-reveal-reason="{{ $reason }}">{{ $reason }}</button>
        @endforeach
    </div>
    <x-forms.textarea label="Documented Reason for Decryption" name="reason" minlength="3" rows="2" required />
    <x-button>Reveal PAN</x-button>
    <p role="status" data-form-status></p>
</form>
<div class="workbench-pan-result" hidden>
    <output aria-label="Revealed PAN"></output>
    <button type="button" class="secondary-link" data-copy-pan>Copy PAN</button>
    <p role="status"></p>
</div>
