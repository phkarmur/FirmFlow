<?php
use FirmFlow\BillingMoney;

$s = $settings;
$states = ['' => 'Choose state…'];
foreach (BillingMoney::STATES as $code => $name) {
    $states[$code] = $code.' · '.$name;
}
$sample = ($s['invoice_prefix'] ?: 'INV').'/'.$s['current_fy'].'/'.str_pad((string) $s['next_invoice_number'], 4, '0', STR_PAD_LEFT);
?>
<form class="bill-settings" method="post" action="<?= e($billingApi('/settings')) ?>" data-api-form data-method="PATCH" data-dirty-form data-reload>
    <section class="report-card bill-card">
        <div class="bill-card-head"><h2><?php icon('Receipt'); ?> Numbering</h2><span class="muted">Next invoice: <strong class="chip chip-mono chip-outline"><?= e($sample) ?></strong></span></div>
        <div class="bill-fields">
            <?php inputField('Invoice prefix', 'invoice_prefix', $s['invoice_prefix'], ['maxlength' => 20, 'pattern' => '[A-Za-z0-9][A-Za-z0-9\-]*']); ?>
            <?php inputField('Next invoice number (FY '.$s['current_fy'].')', 'next_invoice_number', (string) $s['next_invoice_number'], ['type' => 'number', 'min' => 1]); ?>
            <?php inputField('Receipt prefix', 'receipt_prefix', $s['receipt_prefix'], ['maxlength' => 20, 'pattern' => '[A-Za-z0-9][A-Za-z0-9\-]*']); ?>
        </div>
        <p class="field-hint">Numbers run per financial year as PREFIX/FY/0001 and are assigned only when an invoice is issued. Cancelled numbers stay used.</p>
    </section>
    <section class="report-card bill-card">
        <div class="bill-card-head"><h2><?php icon('Percent'); ?> GST</h2></div>
        <div class="bill-fields">
            <?php checkboxField('Firm is registered under GST', 'gst_registered', (bool) (int) $s['gst_registered']); ?>
        </div>
        <div class="bill-fields">
            <?php inputField('Firm GSTIN', 'firm_gstin', $s['firm_gstin'], ['maxlength' => 15, 'class' => 'chip-mono', 'placeholder' => '27ABCDE1234F1Z5']); ?>
            <?php selectField('State (place of business)', 'state_code', $states, $s['state_code']); ?>
            <?php inputField('Firm PAN', 'firm_pan', $s['firm_pan'], ['maxlength' => 10, 'class' => 'chip-mono']); ?>
            <?php inputField('Default GST rate (%)', 'default_gst_rate', rtrim(rtrim((string) $s['default_gst_rate'], '0'), '.'), ['inputmode' => 'decimal']); ?>
            <?php inputField('Default SAC', 'default_sac', $s['default_sac'], ['maxlength' => 8, 'inputmode' => 'numeric', 'list' => 'bill-sac-codes']); ?>
            <?php inputField('Payment terms (days)', 'payment_terms_days', (string) $s['payment_terms_days'], ['type' => 'number', 'min' => 0, 'max' => 365]); ?>
        </div>
        <datalist id="bill-sac-codes">
            <option value="998221">Financial auditing services</option>
            <option value="998222">Accounting and bookkeeping services</option>
            <option value="998231">Corporate tax consulting and preparation</option>
            <option value="998232">Individual tax preparation and planning</option>
            <option value="998311">Management consulting</option>
            <option value="998214">Legal documentation and certification</option>
        </datalist>
        <p class="field-hint">CGST + SGST applies when the client's state matches yours; IGST otherwise. Clients without a GSTIN or a known state are billed intra-state.</p>
    </section>
    <section class="report-card bill-card">
        <div class="bill-card-head"><h2><?php icon('Building2'); ?> Printed on invoices</h2></div>
        <?php textField('Firm address', 'address', $s['address'], ['rows' => 3, 'maxlength' => 1000]); ?>
        <div class="bill-fields">
            <?php inputField('Phone', 'phone', $s['phone'], ['maxlength' => 25]); ?>
            <?php inputField('Email', 'email', $s['email'], ['type' => 'email', 'maxlength' => 254]); ?>
            <?php inputField('Authorised signatory', 'signatory', $s['signatory'], ['maxlength' => 150, 'placeholder' => 'CA Name, Partner (M. No. 123456)']); ?>
        </div>
        <?php textField('Terms & declaration', 'terms', $s['terms'], ['rows' => 3, 'maxlength' => 2000, 'placeholder' => 'e.g. Interest @18% p.a. on payments after the due date. Subject to local jurisdiction.']); ?>
    </section>
    <section class="report-card bill-card">
        <div class="bill-card-head"><h2><?php icon('CreditCard'); ?> Bank details</h2></div>
        <div class="bill-fields">
            <?php inputField('Bank name', 'bank_name', $s['bank_name'], ['maxlength' => 100]); ?>
            <?php inputField('Account name', 'bank_account_name', $s['bank_account_name'], ['maxlength' => 150]); ?>
            <?php inputField('Account number', 'bank_account_number', $s['bank_account_number'], ['maxlength' => 34, 'class' => 'chip-mono']); ?>
            <?php inputField('IFSC', 'bank_ifsc', $s['bank_ifsc'], ['maxlength' => 11, 'class' => 'chip-mono']); ?>
            <?php inputField('Branch', 'bank_branch', $s['bank_branch'], ['maxlength' => 100]); ?>
            <?php inputField('UPI ID', 'upi_id', $s['upi_id'], ['maxlength' => 100]); ?>
        </div>
    </section>
    <div class="bill-submit bill-settings-save">
        <button type="submit" data-dirty-submit><?php icon('CheckCircle2'); ?> Save settings</button>
        <p role="status" data-form-status></p>
    </div>
</form>
