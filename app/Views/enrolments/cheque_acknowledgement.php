<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>

<div class="page-header">
  <div>
    <div class="page-title">Cheque Acknowledgement</div>
    <div class="page-desc">Not a donation receipt — issued once the bank confirms this cheque has cleared</div>
  </div>
  <div class="header-actions">
    <button type="button" class="btn btn-secondary btn-sm" onclick="window.print()">Print</button>
  </div>
</div>

<div class="panel" style="max-width:560px">
  <div class="flash flash-info" style="margin-bottom:16px">Pending clearance — this cheque has been received and logged, but has not yet cleared the bank. The permanent receipt is issued once a Prant Admin or above reconciles it here from the Enrolments list.</div>

  <table class="data-table" style="margin-bottom:4px">
    <tbody>
      <tr><th style="width:160px">Member</th><td><?= esc($member['name'] ?? '') ?></td></tr>
      <tr><th>Phone</th><td><?= esc(mask_phone($member['phone'] ?? '')) ?></td></tr>
      <tr><th>Programme</th><td><?= esc($programme['name'] ?? '') ?></td></tr>
      <tr><th>Amount</th><td><?= fmt_rupees($enrolment->amount) ?></td></tr>
      <tr><th>Cheque number</th><td><?= esc($enrolment->cheque_number ?? '') ?></td></tr>
      <tr><th>Bank</th><td><?= esc($enrolment->cheque_bank_name ?? '') ?></td></tr>
      <tr><th>Branch</th><td><?= esc($enrolment->cheque_branch ?? '—') ?></td></tr>
      <tr><th>Cheque date</th><td><?= $enrolment->cheque_date ? esc(date('d M Y', strtotime($enrolment->cheque_date))) : '—' ?></td></tr>
      <tr><th>Received on</th><td><?= esc(date('d M Y, g:i a', strtotime($enrolment->created_at))) ?></td></tr>
    </tbody>
  </table>
</div>

<?= $this->endSection() ?>
