<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>

<?php
// Local, not a global helper — see national_leaderboard.php for the same
// pattern (Indian digit grouping, e.g. 8,89,405 rather than 889,405).
$indianNumber = static function (int $n): string {
    $neg = $n < 0;
    $n   = (string) abs($n);
    if (strlen($n) <= 3) {
        $out = $n;
    } else {
        $last3 = substr($n, -3);
        $rest  = substr($n, 0, -3);
        $rest  = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $out   = $rest . ',' . $last3;
    }

    return ($neg ? '-' : '') . $out;
};
$pct = static fn ($part, $total) => $total ? round($part / $total * 100, 1) : 0.0;
?>

<div style="background:#0f2a4a;color:#fff;border-radius:12px;padding:24px;margin-bottom:20px;display:flex;flex-wrap:wrap;justify-content:space-between;gap:16px">
  <div>
    <div style="font-size:22px;font-weight:800;letter-spacing:0.5px">HITHACHINTAK ABHIYAN</div>
    <!-- <div style="font-size:12px;opacity:0.85;margin-top:4px;text-transform:uppercase;letter-spacing:0.5px">360° Management Dashboard &middot; Consolidated Performance</div> -->
  </div>
  <div style="text-align:right">
    <form method="get" id="dashboardFilters" style="margin-bottom:6px;display:flex;gap:8px;align-items:center;justify-content:flex-end;flex-wrap:wrap">
      <label style="font-size:11px;opacity:0.85">Programme</label>
      <select name="programme" class="f-input" style="width:auto;padding:4px 8px">
        <option value="">All programmes</option>
        <?php foreach ($programmes as $p): ?>
          <option value="<?= esc($p['code']) ?>" <?= $programmeCode === $p['code'] ? 'selected' : '' ?>><?= esc($p['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <label style="font-size:11px;opacity:0.85">As of</label>
      <input type="date" name="as_of" value="<?= esc($asOf) ?>" class="f-input" style="width:auto;padding:4px 8px">
    </form>
    <div style="font-size:11px;opacity:0.7">Source: live enrolment register</div>
  </div>
</div>

<script <?= csp_script_nonce() ?>>
(function(){
  // Inline onchange="..." attributes are blocked by this app's CSP (same
  // as every other script here — csp_script_nonce() is the only path a
  // script runs through) — auto-submit has to be wired from a real
  // <script> block instead, not an attribute on the elements themselves.
  var form = document.getElementById('dashboardFilters');
  if (!form) { return; }
  Array.prototype.forEach.call(form.querySelectorAll('select, input'), function(el){
    el.addEventListener('change', function(){ form.submit(); });
  });
})();
</script>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:20px">
  <?php
    $tiles = [
      ['label' => 'Total Enrolments', 'value' => $indianNumber($totalEnrolments)],
      ['label' => 'Family Members', 'value' => $indianNumber($familyMemberCount)],
      ['label' => 'Total Persons', 'value' => $indianNumber($totalPersons)],
      ['label' => 'Paid Records', 'value' => $indianNumber($paidRecords) . '  (' . $pct($paidRecords, $totalEnrolments) . '%)'],
      ['label' => 'Remitted', 'value' => $indianNumber($remittedRecords) . '  (' . $pct($remittedRecords, $totalEnrolments) . '%)'],
      ['label' => 'Amount Recorded', 'value' => fmt_rupees($totalAmount)],
      ['label' => 'Karyakartas', 'value' => $indianNumber($karyakartaCount)],
      ['label' => 'Jilas Covered', 'value' => $indianNumber($jilaCount)],
    ];
  ?>
  <?php foreach ($tiles as $tile): ?>
    <div class="panel" style="padding:14px">
      <div style="font-size:10px;font-weight:800;color:var(--ink-faint);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:6px"><?= esc($tile['label']) ?></div>
      <div style="font-size:19px;font-weight:800"><?= esc($tile['value']) ?></div>
    </div>
  <?php endforeach; ?>
</div>

<div style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:16px;margin-bottom:16px" class="grid-2">
  <div class="panel">
    <div class="panel-title" style="margin-bottom:2px">Prant-wise Registrations</div>
    <div class="panel-note" style="margin-bottom:12px">Heads + family members</div>
    <?php if (! $topPrants): ?>
      <div class="panel-note">No receipted enrolments yet.</div>
    <?php endif; ?>
    <?php foreach ($topPrants as $row): ?>
      <div style="margin-bottom:12px">
        <div style="display:flex;justify-content:space-between;font-size:12.5px;margin-bottom:4px">
          <span><?= esc($row['name']) ?></span>
          <span style="font-weight:700"><?= esc($indianNumber($row['count'])) ?> (<?= esc($row['percent']) ?>%)</span>
        </div>
        <div style="background:var(--surface-alt);border-radius:6px;height:8px;overflow:hidden">
          <div style="background:var(--blue-600, #2563eb);height:100%;width:<?= esc(max($row['percent'], 1)) ?>%"></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="panel">
    <div class="panel-title" style="margin-bottom:2px">Top 5 Karyakartas</div>
    <div class="panel-note" style="margin-bottom:10px">Heads + family members</div>
    <?php if (! $topKaryakartas): ?>
      <div class="panel-note">No collections yet.</div>
    <?php endif; ?>
    <?php foreach ($topKaryakartas as $i => $row): ?>
      <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 0;<?= $i ? 'border-top:1px solid var(--border-soft)' : '' ?>">
        <span style="font-size:12.5px"><b style="color:var(--ink-faint);margin-right:6px"><?= $i + 1 ?></b><?= esc($row['name']) ?></span>
        <span style="font-weight:700;font-size:12.5px"><?= esc($indianNumber($row['count'])) ?></span>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="panel">
    <div class="panel-title" style="margin-bottom:2px">Top 5 Jilas</div>
    <div class="panel-note" style="margin-bottom:10px">Heads + family members</div>
    <?php if (! $topJilas): ?>
      <div class="panel-note">No Jila data yet.</div>
    <?php endif; ?>
    <?php foreach ($topJilas as $i => $row): ?>
      <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 0;<?= $i ? 'border-top:1px solid var(--border-soft)' : '' ?>">
        <span style="font-size:12.5px"><b style="color:var(--ink-faint);margin-right:6px"><?= $i + 1 ?></b><?= esc($row['name']) ?></span>
        <span style="font-weight:700;font-size:12.5px"><?= esc($indianNumber($row['count'])) ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:16px" class="grid-2">
  <div class="panel">
    <div class="panel-title" style="margin-bottom:2px">Daily Registration Trend &middot; Last 7 Days</div>
    <div class="panel-note" style="margin-bottom:12px">Heads + family members</div>
    <?php
      $maxCount = 1;
      foreach ($trend as $d) { $maxCount = max($maxCount, $d['count']); }
      $w = 640; $h = 160; $padX = 30; $padTop = 24; $padBottom = 24;
      $innerW = $w - $padX * 2;
      $innerH = $h - $padTop - $padBottom;
      $n = count($trend);
      $points = [];
      foreach ($trend as $i => $d) {
          $x = $n > 1 ? $padX + ($innerW * $i / ($n - 1)) : $padX + $innerW / 2;
          $y = $padTop + $innerH - ($innerH * $d['count'] / $maxCount);
          $points[] = ['x' => $x, 'y' => $y, 'label' => $d['label'], 'count' => $d['count']];
      }
      $polyline = implode(' ', array_map(static fn ($p) => round($p['x'], 1) . ',' . round($p['y'], 1), $points));
    ?>
    <svg viewBox="0 0 <?= $w ?> <?= $h ?>" style="width:100%;height:auto" role="img" aria-label="Daily enrolment trend, last 7 days">
      <polyline points="<?= esc($polyline) ?>" fill="none" stroke="#16a085" stroke-width="2.5"></polyline>
      <?php foreach ($points as $p): ?>
        <circle cx="<?= round($p['x'], 1) ?>" cy="<?= round($p['y'], 1) ?>" r="3.5" fill="#16a085"></circle>
        <text x="<?= round($p['x'], 1) ?>" y="<?= round($p['y'] - 10, 1) ?>" font-size="11" font-weight="700" text-anchor="middle" fill="var(--ink)"><?= esc($indianNumber($p['count'])) ?></text>
        <text x="<?= round($p['x'], 1) ?>" y="<?= $h - 4 ?>" font-size="10" text-anchor="middle" fill="var(--ink-faint)"><?= esc($p['label']) ?></text>
      <?php endforeach; ?>
    </svg>
  </div>

  <div class="panel">
    <div class="panel-title" style="margin-bottom:12px">Payment &amp; Member Mix</div>
    <?php
      $mixRows = [
        ['label' => 'UPI', 'value' => $upiCount, 'total' => $upiCount + $cashCount, 'color' => 'var(--blue-600, #2563eb)'],
        ['label' => 'Cash', 'value' => $cashCount, 'total' => $upiCount + $cashCount, 'color' => '#d97706'],
        ['label' => 'Head of Family', 'value' => $headCount, 'total' => $headCount + $familyMemberCount, 'color' => '#16a085'],
        ['label' => 'Family Member', 'value' => $familyMemberCount, 'total' => $headCount + $familyMemberCount, 'color' => 'var(--blue-600, #2563eb)'],
      ];
    ?>
    <?php foreach ($mixRows as $row): ?>
      <div style="margin-bottom:12px">
        <div style="display:flex;justify-content:space-between;font-size:11.5px;text-transform:uppercase;font-weight:700;color:var(--ink-faint);margin-bottom:4px">
          <span><?= esc($row['label']) ?></span>
          <span><?= esc($indianNumber($row['value'])) ?> (<?= esc($pct($row['value'], $row['total'])) ?>%)</span>
        </div>
        <div style="background:var(--surface-alt);border-radius:6px;height:7px;overflow:hidden">
          <div style="background:<?= $row['color'] ?>;height:100%;width:<?= esc(max($pct($row['value'], $row['total']), 1)) ?>%"></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="panel">
    <div class="panel-title" style="margin-bottom:12px">Management Snapshot</div>
    <div style="font-size:12px">
      <div style="color:var(--ink-faint);margin-bottom:2px">Top contributing Prant</div>
      <div style="font-weight:700;margin-bottom:12px"><?= $topPrant ? esc($topPrant['name']) . ' (' . esc($topPrant['percent']) . '%)' : '—' ?></div>

      <div style="color:var(--ink-faint);margin-bottom:2px">Highest daily enrolment</div>
      <div style="font-weight:700;margin-bottom:12px"><?= $peakDay ? esc($peakDay['label']) . ' — ' . esc($indianNumber($peakDay['count'])) : '—' ?></div>

      <div style="color:var(--ink-faint);margin-bottom:2px">Payment mix</div>
      <div style="font-weight:700;margin-bottom:12px"><?= esc($pct($upiCount, $upiCount + $cashCount)) ?>% UPI</div>

      <div style="color:var(--ink-faint);margin-bottom:2px">Data completeness</div>
      <div style="font-weight:700"><?= $blankCount ? esc($indianNumber($blankCount)) . ' record' . ($blankCount === 1 ? '' : 's') . ' missing Jila/Karyakarta' : 'No blank Jila/Karyakarta' ?></div>
    </div>
  </div>
</div>


<?php
  $programmeLabel = 'all programmes';
  if ($programmeCode !== '') {
      foreach ($programmes as $p) {
          if ($p['code'] === $programmeCode) { $programmeLabel = $p['name']; break; }
      }
  }
?>
<p class="panel-note" style="margin-top:16px">"Total Enrolments" counts receipted enrolment records (Paid, Cash Pending Remit, Remitted) for <?= esc($programmeLabel) ?>, as of <?= esc(date('d M Y', strtotime($asOf))) ?>, 23:59 — every other count on this page (Total Persons, the Prant/Karyakarta/Jila breakdowns, the daily trend) adds each record's family members on top, same "heads + family" convention used throughout this app. Amount is the sum of the Amount field across those records.</p>

<?= $this->endSection() ?>
