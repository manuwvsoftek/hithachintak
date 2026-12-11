<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>

<div class="page-header">
  <div>
    <div class="page-title">Hithachintak Summary</div>
    <div class="page-desc">Headcount by Jila/Prakhand for one Prant, with each Prakhand's top-collecting Karyakarta — cumulative up to the chosen date</div>
  </div>
</div>

<div class="panel">
  <form class="filter-row" method="get">
    <select name="prant_id" class="js-auto-submit">
      <?php foreach ($prants as $p): ?>
        <option value="<?= $p['id'] ?>" <?= $prantId === (int) $p['id'] ? 'selected' : '' ?>><?= esc($p['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <input type="date" name="as_of" class="js-auto-submit" value="<?= esc($asOf) ?>" title="As of date">
    <button type="submit" class="btn btn-secondary btn-sm">Apply</button>
  </form>
</div>

<div class="panel">
  <div class="panel-head">
    <div class="panel-title">Online Hithachintak details as on <?= esc(date('j/n/Y', strtotime($asOf))) ?></div>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Jila</th>
          <th>Prakhand</th>
          <th>Hithachintak</th>
          <th>Jila total</th>
          <th>Highest Individual</th>
          <th>Count</th>
        </tr>
      </thead>
      <tbody>
      <?php if (! $jilaGroups): ?>
        <tr><td colspan="6" class="panel-note">No Jila/Prakhand data found for this Prant.</td></tr>
      <?php endif; ?>
      <?php foreach ($jilaGroups as $group): ?>
        <?php $rowspan = count($group['prakhands']); $first = true; ?>
        <?php foreach ($group['prakhands'] as $pk): ?>
          <tr>
            <?php if ($first): ?>
              <td rowspan="<?= $rowspan ?>" style="font-weight:700;vertical-align:top"><?= esc($group['jila_name']) ?></td>
            <?php endif; ?>
            <td><?= esc($pk['prakhand_name']) ?></td>
            <td class="num"><?= number_format($pk['count']) ?></td>
            <?php if ($first): ?>
              <td rowspan="<?= $rowspan ?>" class="num" style="font-weight:700;vertical-align:top"><?= number_format($group['total']) ?></td>
            <?php endif; ?>
            <td><?= esc($pk['top_name']) ?></td>
            <td class="num"><?= number_format($pk['top_count']) ?></td>
          </tr>
          <?php $first = false; ?>
        <?php endforeach; ?>
      <?php endforeach; ?>
      </tbody>
      <?php if ($jilaGroups): ?>
      <tfoot>
        <tr>
          <td colspan="2" style="font-weight:700">Grand Total</td>
          <td class="num" style="font-weight:700"><?= number_format($grandTotal) ?></td>
          <td colspan="3"></td>
        </tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<?= $this->endSection() ?>
