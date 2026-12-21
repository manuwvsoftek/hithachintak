<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>

<div class="page-header">
  <div>
    <div class="page-title">Shared Gateway Accounts</div>
    <div class="page-desc">Every real Cashfree/Razorpay merchant account currently shared by more than one Prant — e.g. a Prant temporarily set up to collect through another Prant's gateway while its own wasn't active yet. Current configuration only; no history of past changes is kept.</div>
  </div>
</div>

<div class="panel">
  <form method="get" class="filter-row">
    <div class="field">
      <label class="f-label">Totals as of</label>
      <input type="date" name="as_of" class="f-input" value="<?= esc($asOf) ?>">
    </div>
    <button type="submit" class="btn btn-secondary btn-sm" style="align-self:flex-end">Update</button>
  </form>
</div>

<?php if (! $report): ?>
  <div class="panel">
    <div class="panel-note">No Prant currently shares a gateway merchant account with another Prant.</div>
  </div>
<?php endif; ?>

<?php foreach ($report as $group): ?>
  <div class="panel">
    <div class="panel-title" style="margin-bottom:4px"><?= esc(ucfirst($group['provider'])) ?> — shared merchant account</div>
    <div class="panel-note" style="margin-bottom:14px">
      <?= count($group['prants']) ?> Prants share this account. Total collected across all of them: <b><?= fmt_rupees($group['total']) ?></b>.
      Whoever actually owns this merchant account should settle the other Prants' shares separately.
    </div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Prant</th><th class="num">Amount collected</th></tr></thead>
        <tbody>
          <?php foreach ($group['prants'] as $row): ?>
            <tr>
              <td><?= esc($row['prant_name']) ?></td>
              <td class="num"><?= fmt_rupees($row['amount']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endforeach; ?>

<?= $this->endSection() ?>
