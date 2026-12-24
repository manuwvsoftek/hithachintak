<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>

<div class="page-header">
  <div><div class="page-title">Confirm Cheque Received</div></div>
</div>

<div class="panel" style="max-width:480px">
  <p class="panel-note" style="margin-bottom:16px">Confirm the cheque below was physically received before this enrolment is created. It stays as an acknowledgement — no receipt yet — until the bank clears it and a Prant Admin or above reconciles it from the Enrolments list.</p>

  <table class="data-table" style="margin-bottom:18px">
    <tbody>
      <tr><th style="width:140px">Member</th><td><?= esc($memberName) ?></td></tr>
      <tr><th>Cheque number</th><td><?= esc($chequeNumber) ?></td></tr>
      <tr><th>Bank</th><td><?= esc($chequeBankName) ?></td></tr>
      <tr><th>Branch</th><td><?= esc($chequeBranch) ?></td></tr>
      <tr><th>Cheque date</th><td><?= $chequeDate ? esc(date('d M Y', strtotime($chequeDate))) : '—' ?></td></tr>
    </tbody>
  </table>

  <form action="<?= esc($actionUrl) ?>" method="post" style="display:flex;gap:10px;flex-wrap:wrap">
    <?= csrf_field() ?>
    <input type="hidden" name="cheque_received" value="yes">
    <button type="submit" class="btn btn-primary">Yes, cheque received</button>
    <a class="btn btn-ghost" href="<?= esc($backUrl) ?>">Go back and fix something</a>
  </form>
  <form action="<?= esc($actionUrl) ?>" method="post" style="margin-top:8px">
    <?= csrf_field() ?>
    <input type="hidden" name="cheque_received" value="no">
    <button type="submit" class="btn btn-ghost btn-sm">Not yet — save as draft</button>
  </form>
</div>

<?= $this->endSection() ?>
