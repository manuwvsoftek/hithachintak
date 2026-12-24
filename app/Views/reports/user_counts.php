<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>

<?php $exportQuery = http_build_query($_GET); ?>

<div class="page-header">
  <div>
    <div class="page-title">User-wise Enrolment Counts</div>
    <div class="page-desc">Every user ranked by total headcount (heads + family members), highest to lowest</div>
  </div>
  <div class="header-actions">
    <a class="btn btn-navy btn-sm" href="<?= site_url('admin/reports/user-counts/export.csv') . '?' . $exportQuery ?>" target="_blank" rel="noopener">Export CSV</a>
    <a class="btn btn-navy btn-sm" href="<?= site_url('admin/reports/user-counts/export.xlsx') . '?' . $exportQuery ?>" target="_blank" rel="noopener">Export Excel</a>
    <a class="btn btn-navy btn-sm" href="<?= site_url('admin/reports/user-counts/export.pdf') . '?' . $exportQuery ?>" target="_blank" rel="noopener">Export PDF</a>
  </div>
</div>

<div class="panel" style="margin-bottom:16px">
  <form method="get" id="userCountsFilters">
    <div class="filter-row">
      <input type="date" name="from" value="<?= esc($from) ?>" title="From date">
      <input type="date" name="to" value="<?= esc($to) ?>" title="To date">
    </div>

    <div class="section-label" style="margin:14px 0 8px;font-size:11px;font-weight:800;color:var(--blue-700);text-transform:uppercase">Location (any combination, leave blank for all)</div>
    <?php
      // A bare <style> block here is silently dropped by this app's CSP
      // (it needs a nonce the same way <script> does, which plain <style>
      // doesn't carry) — that's why an earlier version of this page never
      // actually got the compact scrollable box or the mobile reflow
      // despite the CSS being right there in the markup. Inline style
      // attributes aren't subject to that same restriction (used
      // throughout this app already), so every rule below is inline
      // instead. auto-fit/minmax reflows from 3 columns down to 1 on a
      // narrow screen on its own — no media query needed for that part.
      $locGridStyle  = 'display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px';
      $locListStyle  = 'max-height:220px;overflow-y:auto;border:1px solid var(--border-soft);border-radius:8px;padding:6px 10px;margin-top:6px';
      $locItemStyle  = 'display:block;padding:4px 0;font-weight:400';
    ?>
    <div style="<?= $locGridStyle ?>">
      <div class="field">
        <label class="f-label">Prant</label>
        <select class="f-input" name="prant_id" id="prantSelect">
          <option value="">— All Prants —</option>
          <?php foreach ($prants as $p): ?>
            <option value="<?= esc($p['id']) ?>" <?= in_array((int) $p['id'], $selectedPrantIds, true) ? 'selected' : '' ?>><?= esc($p['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label class="f-label">Jila</label>
        <input class="f-input multi-filter-box" type="search" placeholder="Search Jila…" data-target="jilaCheckList">
        <div style="<?= $locListStyle ?>" id="jilaCheckList">
          <?php foreach ($jilas as $j): ?>
            <label class="check-item" style="<?= $locItemStyle ?>" data-prant-id="<?= esc($j['prant_id']) ?>"><input type="checkbox" name="jila_id[]" value="<?= esc($j['id']) ?>" <?= in_array((int) $j['id'], $selectedJilaIds, true) ? 'checked' : '' ?>> <?= esc($j['name']) ?></label>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="field">
        <label class="f-label">Prakhand</label>
        <input class="f-input multi-filter-box" type="search" placeholder="Search Prakhand…" data-target="prakhandCheckList">
        <div style="<?= $locListStyle ?>" id="prakhandCheckList">
          <?php foreach ($prakhands as $pk): ?>
            <label class="check-item" style="<?= $locItemStyle ?>" data-jila-id="<?= esc($pk['jila_id']) ?>"><input type="checkbox" name="prakhand_id[]" value="<?= esc($pk['id']) ?>" <?= in_array((int) $pk['id'], $selectedPrakhandIds, true) ? 'checked' : '' ?>> <?= esc($pk['name']) ?></label>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <div style="margin-top:14px">
      <button type="submit" class="btn btn-primary btn-sm">Apply Filters</button>
      <a class="btn btn-ghost btn-sm" href="<?= site_url('admin/reports/user-counts') ?>">Clear</a>
    </div>
  </form>
</div>

<div class="panel">
  <div class="panel-title" style="margin-bottom:4px">Results</div>
  <p class="panel-note" style="margin-bottom:12px"><?= number_format(count($rows)) ?> user<?= count($rows) === 1 ? '' : 's' ?></p>
  <div style="overflow-x:auto">
    <table class="data-table">
      <thead>
        <tr>
          <th>User</th>
          <th>Phone</th>
          <th>Role</th>
          <th>Prant</th>
          <th>Jila</th>
          <th>Prakhand</th>
          <th class="num">Enrolment Count</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><?= esc($r['name']) ?></td>
            <td class="num"><?= esc(mask_phone($r['phone'])) ?></td>
            <td><?= esc($r['role']) ?></td>
            <td><?= esc($r['prant']) ?></td>
            <td><?= esc($r['jila']) ?></td>
            <td><?= esc($r['prakhand']) ?></td>
            <td class="num"><?= number_format($r['count']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (! $rows): ?>
          <tr><td colspan="7" class="panel-note">No enrolments match these filters.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script <?= csp_script_nonce() ?>>
(function(){
  var prantSelect  = document.getElementById('prantSelect');
  var jilaList     = document.getElementById('jilaCheckList');
  var prakhandList = document.getElementById('prakhandCheckList');

  function checkboxItems(container){
    return Array.prototype.slice.call(container.querySelectorAll('.check-item'));
  }

  function checkedValues(container){
    return checkboxItems(container)
      .filter(function(item){ return item.querySelector('input').checked; })
      .map(function(item){ return item.querySelector('input').value; });
  }

  function searchQuery(container){
    var box = document.querySelector('.multi-filter-box[data-target="' + container.id + '"]');
    return box ? box.value.trim().toLowerCase() : '';
  }

  function applySearchOnly(container){
    var q = searchQuery(container);
    checkboxItems(container).forEach(function(item){
      item.style.display = (! q || item.textContent.toLowerCase().indexOf(q) !== -1) ? '' : 'none';
    });
  }

  // ---- Cascading: Prant is a single pick, so this is simpler than a
  // multi-select intersection — Jila narrows to just that one Prant's
  // own Jilas (and Prakhand narrows the same way once a Jila is picked)
  // — otherwise every Jila/Prakhand in the whole system shows at once,
  // which is unusable once there are more than a handful. Combined with
  // each list's own text-search filter above (an item only shows when
  // BOTH the parent-selection match AND the search-text match pass), and
  // a selection that's no longer visible is unchecked so the submitted
  // filter never silently includes something the admin can no longer see
  // checked. No restriction at all (every item visible) when no Prant is
  // picked yet. ----
  function updateJila(){
    var selectedPrantId = prantSelect.value;
    var q = searchQuery(jilaList);
    checkboxItems(jilaList).forEach(function(item){
      var matchesParent = ! selectedPrantId || item.getAttribute('data-prant-id') === selectedPrantId;
      var matchesSearch = ! q || item.textContent.toLowerCase().indexOf(q) !== -1;
      item.style.display = (matchesParent && matchesSearch) ? '' : 'none';
      if (! matchesParent) { item.querySelector('input').checked = false; }
    });
    updatePrakhand();
  }

  function updatePrakhand(){
    // Narrow by selected Jilas directly if any are checked; otherwise by
    // the single selected Prant (so picking just a Prant still narrows
    // Prakhand, without requiring a Jila pick too); otherwise no
    // restriction.
    var selectedJilaIds = checkedValues(jilaList);
    var allowedJilaIds = null;
    if (selectedJilaIds.length) {
      allowedJilaIds = selectedJilaIds;
    } else if (prantSelect.value) {
      var selectedPrantId = prantSelect.value;
      allowedJilaIds = checkboxItems(jilaList)
        .filter(function(item){ return item.getAttribute('data-prant-id') === selectedPrantId; })
        .map(function(item){ return item.querySelector('input').value; });
    }

    var q = searchQuery(prakhandList);
    checkboxItems(prakhandList).forEach(function(item){
      var matchesParent = allowedJilaIds === null || allowedJilaIds.indexOf(item.getAttribute('data-jila-id')) !== -1;
      var matchesSearch = ! q || item.textContent.toLowerCase().indexOf(q) !== -1;
      item.style.display = (matchesParent && matchesSearch) ? '' : 'none';
      if (! matchesParent) { item.querySelector('input').checked = false; }
    });
  }

  prantSelect.addEventListener('change', updateJila);
  jilaList.addEventListener('change', updatePrakhand);

  document.querySelectorAll('.multi-filter-box').forEach(function(box){
    var target = document.getElementById(box.getAttribute('data-target'));
    if (! target) { return; }
    box.addEventListener('input', function(){
      if (target === jilaList) { updateJila(); }
      else if (target === prakhandList) { updatePrakhand(); }
      else { applySearchOnly(target); }
    });
  });

  // Reflect whatever's already checked (e.g. after submitting once, or
  // the browser restoring form state on back-navigation) as soon as the
  // page loads, not just after the next change event.
  updateJila();
})();
</script>

<?= $this->endSection() ?>
