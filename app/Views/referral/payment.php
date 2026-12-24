<?= $this->extend('layouts/public_full') ?>
<?= $this->section('content') ?>

<h2>Complete your payment</h2>

<?php if (! $gatewayReady): ?>
  <div class="flash flash-error">Online payment isn't available for this location right now — please contact whoever shared this link with you.</div>
<?php else: ?>
  <div class="panel">
    <div class="panel-title" style="margin-bottom:4px">Pay online</div>
    <p class="panel-note" style="margin-bottom:12px">You'll be redirected to pay <?= fmt_rupees($enrolment->amount) ?> via UPI/card. Your receipt will be sent to you right after payment.</p>
    <form action="<?= site_url($linkPrefix . '/' . $token . '/payment/' . $enrolment->id . '/pay/upi') ?>" method="post" id="upiForm">
      <?= csrf_field() ?>
      <?= $this->include('enrolments/_gateway_picker') ?>
      <button type="submit" class="btn btn-primary btn-block">Pay <?= fmt_rupees($enrolment->amount) ?> now</button>
    </form>
  </div>
<?php endif; ?>

<?php if ($autoPay && $gatewayReady): ?>
<script <?= csp_script_nonce() ?>>
(function(){
  var form = document.getElementById('upiForm');
  if (form) { form.submit(); }
})();
</script>
<?php endif; ?>

<?= $this->endSection() ?>
