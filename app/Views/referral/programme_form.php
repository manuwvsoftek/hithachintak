<?= $this->extend('layouts/public_full') ?>
<?= $this->section('content') ?>

<h2>Register for <?= esc($programme['name']) ?></h2>
<p class="panel-note" style="margin-bottom:16px">Fill in your own details below and pay online — your receipt will be sent to you by SMS/email right after payment.</p>

<?php if ($programmeClosed): ?>
  <div class="flash flash-error"><?= esc($programme['name']) ?> registration is currently closed. Please check back later.</div>
<?php elseif ($brokenLink): ?>
  <div class="flash flash-error">This registration link isn't set up correctly — please contact whoever shared it with you.</div>
<?php else: ?>
<form action="<?= site_url('rp/' . $token) ?>" method="post" id="referralForm" novalidate>
  <?= csrf_field() ?>

  <div class="panel-note" id="locationContext" style="margin-bottom:14px;font-weight:600"></div>

  <div class="form-grid">
    <?php if (in_array($locationPicker['type'], ['cascade', 'prant'], true)): ?>
      <div class="field">
        <label class="f-label">Prant <span class="required-mark">*</span></label>
        <select class="f-input" id="prantSelect" name="prant_id" required>
          <option value="">— Select Prant —</option>
          <?php foreach ($locationPicker['top'] as $p): ?>
            <option value="<?= esc($p['id']) ?>" <?= old('prant_id') == $p['id'] ? 'selected' : '' ?>><?= esc($p['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label class="f-label">Jila <span class="required-mark">*</span></label>
        <select class="f-input" id="jilaSelect" name="jila_id" required><option value="">—</option></select>
      </div>
      <div class="field" style="grid-column:1/-1">
        <label class="f-label">Prakhand <span class="required-mark">*</span></label>
        <select class="f-input" id="prakhandSelect" name="prakhand_id" required><option value="">—</option></select>
      </div>
    <?php elseif ($locationPicker['type'] === 'jila'): ?>
      <input type="hidden" id="prantHidden" name="prant_id" value="">
      <div class="field">
        <label class="f-label">Jila <span class="required-mark">*</span></label>
        <select class="f-input" id="jilaTopSelect" name="jila_id" required>
          <option value="">— Select Jila —</option>
          <?php foreach ($locationPicker['top'] as $j): ?>
            <option value="<?= esc($j['id']) ?>" data-prant-id="<?= esc($j['prant_id']) ?>" <?= old('jila_id') == $j['id'] ? 'selected' : '' ?>><?= esc($j['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field" style="grid-column:1/-1">
        <label class="f-label">Prakhand <span class="required-mark">*</span></label>
        <select class="f-input" id="prakhandSelect" name="prakhand_id" required><option value="">—</option></select>
      </div>
    <?php elseif ($locationPicker['type'] === 'prakhand'): ?>
      <input type="hidden" id="prantHidden" name="prant_id" value="">
      <input type="hidden" id="jilaHidden" name="jila_id" value="">
      <div class="field" style="grid-column:1/-1">
        <label class="f-label">Prakhand <span class="required-mark">*</span></label>
        <select class="f-input" id="prakhandTopSelect" name="prakhand_id" required>
          <option value="">— Select Prakhand —</option>
          <?php foreach ($locationPicker['top'] as $pk): ?>
            <option value="<?= esc($pk['id']) ?>" data-jila-id="<?= esc($pk['jila_id']) ?>" data-prant-id="<?= esc($pk['prant_id']) ?>" <?= old('prakhand_id') == $pk['id'] ? 'selected' : '' ?>><?= esc($pk['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
    <div class="field">
      <label class="f-label">Full name <span class="required-mark">*</span></label>
      <input class="f-input" id="memberFirstName" name="member_first_name" value="<?= esc(old('member_first_name') ?? '') ?>" required>
    </div>
    <div class="field">
      <label class="f-label">Age<span class="required-mark">*</span></label>
      <input class="f-input" id="ageOrDob" name="age_or_dob" value="<?= esc(old('age_or_dob') ?? '') ?>" placeholder="e.g. 35" required>
    </div>
    <div class="field">
      <label class="f-label">Gender <span class="required-mark">*</span></label>
      <select class="f-input" id="genderSelect" name="gender" required>
        <option value="Male" <?= old('gender') === 'Male' ? 'selected' : '' ?>>Male</option>
        <option value="Female" <?= old('gender') === 'Female' ? 'selected' : '' ?>>Female</option>
        <option value="Other" <?= old('gender') === 'Other' ? 'selected' : '' ?>>Other</option>
      </select>
    </div>
    <div class="field">
      <label class="f-label">Profession</label>
      <select class="f-input" id="professionSelect">
        <option value="">— Profession —</option>
        <?php foreach ($professions as $p): ?>
          <option value="<?= esc($p) ?>"><?= esc($p) ?></option>
        <?php endforeach; ?>
      </select>
      <input class="f-input" id="professionOther" style="display:none;margin-top:6px" placeholder="Please specify">
      <input type="hidden" name="profession" id="professionValue" value="<?= esc(old('profession') ?? '') ?>">
    </div>
    <div class="field">
      <label class="f-label">Mobile number <span class="required-mark">*</span></label>
      <input class="f-input" id="memberPhone" name="member_phone" value="<?= esc(old('member_phone') ?? '') ?>" inputmode="numeric" maxlength="10" placeholder="10-digit mobile number" required>
      <div class="field-note" id="phoneNote"></div>
    </div>
    <div class="field">
      <label class="f-label">Email</label>
      <input class="f-input" type="email" name="email" value="<?= esc(old('email') ?? '') ?>">
    </div>
    <div class="field" style="grid-column:1/-1">
      <label class="f-label">Address <span class="required-mark">*</span></label>
      <textarea class="f-input" name="address" rows="2" required><?= esc(old('address') ?? '') ?></textarea>
    </div>
    <div class="field">
      <label class="f-label">PIN code</label>
      <input class="f-input" name="pincode" value="<?= esc(old('pincode') ?? '') ?>" inputmode="numeric" maxlength="6">
    </div>
    <div class="field">
      <label class="f-label">Amount (₹) <span class="required-mark">*</span></label>
      <input class="f-input" type="number" inputmode="decimal" id="amountInput" name="amount" min="<?= $programme['mode'] === 'min' ? (float) $programme['rate'] : 1 ?>" step="1" value="<?= esc(old('amount') ?? '') ?>" required>
      <div class="field-note" id="amountHelp"><?= $programme['mode'] === 'min' ? ('Minimum ' . fmt_rupees((float) $programme['rate']) . '.') : 'Enter any amount.' ?></div>
    </div>
    <?php if ($programme['pan_threshold'] !== null): ?>
    <div class="field" id="panField" style="display:none">
      <label class="f-label">PAN <span class="required-mark">*</span></label>
      <input class="f-input" id="memberPan" name="member_pan" maxlength="10" style="text-transform:uppercase" value="<?= esc(old('member_pan') ?? '') ?>">
      <div class="field-note">Required for amounts above <?= fmt_rupees((float) $programme['pan_threshold']) ?>.</div>
    </div>
    <?php endif; ?>
  </div>

  <?php if (! empty($programme['supports_family_members'])): ?>
  <div class="section-label" style="margin:16px 0 10px;font-size:11px;font-weight:800;text-transform:uppercase">Add family members (optional)</div>
  <div style="font-size:11px;color:var(--ink-faint);margin-bottom:8px" id="familyMembersNote">Up to 9 additional family members.</div>
  <div id="familyList"></div>
  <button type="button" class="btn btn-ghost btn-sm" id="addFamilyBtn">+ Add person</button>
  <?php endif; ?>

  <div style="display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:flex-end;gap:12px;margin-top:20px;padding-top:16px;border-top:1px solid var(--border-soft)">
    <button type="submit" class="btn btn-primary" id="submitBtn" style="flex:1;min-width:160px">Continue to payment</button>
  </div>
</form>

<script <?= csp_script_nonce() ?>>
(function(){
  var MAX_FAMILY_MEMBERS = 9;
  var MIN_AGE = <?= (int) ($programme['min_age'] ?? 0) ?>;
  var PROFESSIONS = <?= json_encode($professions) ?>;
  var SUPPORTS_FAMILY = <?= ! empty($programme['supports_family_members']) ? 'true' : 'false' ?>;

  // ---- "Registering under — Prant: X · Jila: Y · Prakhand: Z" summary,
  // so the registrant can see whatever's already fixed by the link
  // owner's own role, not just whatever they still need to pick. Seeded
  // from whichever tiers are already known server-side (buildLocationPicker()'s
  // *Name fields); each type's own change listener below fills in the
  // rest as the registrant picks it, using the *NameMap lookups for a
  // parent tier that only becomes known once a narrower one is chosen. ----
  var PRANT_NAMES = <?= json_encode($locationPicker['prantNameMap']) ?>;
  var JILA_NAMES = <?= json_encode($locationPicker['jilaNameMap']) ?>;
  var loc = {
    prant: <?= json_encode($locationPicker['prantName']) ?>,
    jila: <?= json_encode($locationPicker['jilaName']) ?>,
    prakhand: <?= json_encode($locationPicker['prakhandName']) ?>
  };
  var locationContextEl = document.getElementById('locationContext');
  function renderLocationContext(){
    var parts = [];
    if (loc.prant) { parts.push('Prant: ' + loc.prant); }
    if (loc.jila) { parts.push('Jila: ' + loc.jila); }
    if (loc.prakhand) { parts.push('Prakhand: ' + loc.prakhand); }
    locationContextEl.textContent = parts.length ? ('Registering under — ' + parts.join(' · ')) : '';
  }
  renderLocationContext();

  <?php if (in_array($locationPicker['type'], ['cascade', 'prant', 'jila'], true)): ?>
  var ALL_PRAKHANDS = <?= json_encode($locationPicker['prakhands']) ?>;
  function fillSelect(sel, items){
    sel.innerHTML = '<option value="">—</option>';
    items.forEach(function(it){
      var opt = document.createElement('option');
      opt.value = it.id; opt.textContent = it.name;
      sel.appendChild(opt);
    });
  }
  <?php endif; ?>

  <?php if (in_array($locationPicker['type'], ['cascade', 'prant'], true)): ?>
  // ---- Prant (owner's own tier, or every Prant for Dev/Super Admin) ->
  // Jila -> Prakhand cascade — the whole Jila/Prakhand tree is embedded
  // above rather than fetched (the public form has no login-gated lookup
  // endpoint to call), filtered client-side as each level is picked.
  // Narrowing into Jila/Prakhand is always optional here — only the top
  // Prant choice is required. ----
  (function(){
    var ALL_JILAS = <?= json_encode($locationPicker['jilas']) ?>;
    var prantSelect = document.getElementById('prantSelect');
    var jilaSelect = document.getElementById('jilaSelect');
    var prakhandSelect = document.getElementById('prakhandSelect');

    prantSelect.addEventListener('change', function(){
      var jilas = ALL_JILAS.filter(function(j){ return String(j.prant_id) === prantSelect.value; });
      fillSelect(jilaSelect, jilas);
      fillSelect(prakhandSelect, []);
      loc.prant = prantSelect.value ? prantSelect.options[prantSelect.selectedIndex].text : null;
      loc.jila = null; loc.prakhand = null;
      renderLocationContext();
    });

    jilaSelect.addEventListener('change', function(){
      var prakhands = ALL_PRAKHANDS.filter(function(pk){ return String(pk.jila_id) === jilaSelect.value; });
      fillSelect(prakhandSelect, prakhands);
      loc.jila = jilaSelect.value ? jilaSelect.options[jilaSelect.selectedIndex].text : null;
      loc.prakhand = null;
      renderLocationContext();
    });

    prakhandSelect.addEventListener('change', function(){
      loc.prakhand = prakhandSelect.value ? prakhandSelect.options[prakhandSelect.selectedIndex].text : null;
      renderLocationContext();
    });
  })();
  <?php elseif ($locationPicker['type'] === 'jila'): ?>
  // ---- Jila (owner's own assigned Jilas only) -> Prakhand cascade.
  // Prant is derived automatically from whichever Jila is picked (each
  // option carries its own data-prant-id) — never a separate choice. ----
  (function(){
    var jilaSelect = document.getElementById('jilaTopSelect');
    var prakhandSelect = document.getElementById('prakhandSelect');
    var prantHidden = document.getElementById('prantHidden');

    jilaSelect.addEventListener('change', function(){
      var opt = jilaSelect.options[jilaSelect.selectedIndex];
      prantHidden.value = opt ? (opt.getAttribute('data-prant-id') || '') : '';
      var prakhands = ALL_PRAKHANDS.filter(function(pk){ return String(pk.jila_id) === jilaSelect.value; });
      fillSelect(prakhandSelect, prakhands);
      loc.prant = (opt && PRANT_NAMES[opt.getAttribute('data-prant-id')]) || loc.prant;
      loc.jila = jilaSelect.value ? opt.text : null;
      loc.prakhand = null;
      renderLocationContext();
    });
    prakhandSelect.addEventListener('change', function(){
      loc.prakhand = prakhandSelect.value ? prakhandSelect.options[prakhandSelect.selectedIndex].text : null;
      renderLocationContext();
    });
    // Prefill on a bounce-back from a failed submit, since the Jila may
    // already be selected via old() on page load.
    if (jilaSelect.value) { jilaSelect.dispatchEvent(new Event('change')); }
  })();
  <?php elseif ($locationPicker['type'] === 'prakhand'): ?>
  // ---- Prakhand (owner's own assigned Prakhands only) — the finest
  // tier, nothing to narrow further. Jila and Prant both derive
  // automatically from whichever Prakhand is picked (each option carries
  // its own data-jila-id/data-prant-id). ----
  (function(){
    var prakhandSelect = document.getElementById('prakhandTopSelect');
    var jilaHidden = document.getElementById('jilaHidden');
    var prantHidden = document.getElementById('prantHidden');

    prakhandSelect.addEventListener('change', function(){
      var opt = prakhandSelect.options[prakhandSelect.selectedIndex];
      jilaHidden.value = opt ? (opt.getAttribute('data-jila-id') || '') : '';
      prantHidden.value = opt ? (opt.getAttribute('data-prant-id') || '') : '';
      loc.jila = (opt && JILA_NAMES[opt.getAttribute('data-jila-id')]) || loc.jila;
      loc.prant = (opt && PRANT_NAMES[opt.getAttribute('data-prant-id')]) || loc.prant;
      loc.prakhand = prakhandSelect.value ? opt.text : null;
      renderLocationContext();
    });
    if (prakhandSelect.value) { prakhandSelect.dispatchEvent(new Event('change')); }
  })();
  <?php endif; ?>

  // ---- Profession: preset dropdown, "Others" reveals a free-text field
  // (same pattern as the admin New Enrolment form) ----
  function wireProfession(selectEl, otherEl, hiddenEl){
    function sync(){
      if (selectEl.value === 'Others/अन्य' || selectEl.value === 'Others') {
        otherEl.style.display = '';
        hiddenEl.value = otherEl.value;
      } else {
        otherEl.style.display = 'none';
        hiddenEl.value = selectEl.value;
      }
    }
    selectEl.addEventListener('change', sync);
    otherEl.addEventListener('input', function(){ hiddenEl.value = otherEl.value; });
    sync();
  }

  function setProfessionValue(selectEl, otherEl, hiddenEl, value){
    var isPreset = value && PROFESSIONS.indexOf(value) !== -1 && value !== 'Others/अन्य' && value !== 'Others';
    if (value && !isPreset) {
      selectEl.value = PROFESSIONS.indexOf('Others/अन्य') !== -1 ? 'Others/अन्य' : 'Others';
      otherEl.value = value;
    } else {
      selectEl.value = value || '';
      otherEl.value = '';
    }
    otherEl.style.display = (selectEl.value === 'Others/अन्य' || selectEl.value === 'Others') ? '' : 'none';
    hiddenEl.value = value || '';
  }

  wireProfession(
    document.getElementById('professionSelect'),
    document.getElementById('professionOther'),
    document.getElementById('professionValue')
  );
  if (document.getElementById('professionValue').value) {
    setProfessionValue(
      document.getElementById('professionSelect'),
      document.getElementById('professionOther'),
      document.getElementById('professionValue'),
      document.getElementById('professionValue').value
    );
  }

  var form = document.getElementById('referralForm');
  var memberFirstName = document.getElementById('memberFirstName');
  var ageOrDob = document.getElementById('ageOrDob');
  var memberPhone = document.getElementById('memberPhone');
  var phoneNote = document.getElementById('phoneNote');
  var amountInput = document.getElementById('amountInput');

  // ---- Instant mobile-number format feedback — no server round-trip
  // needed for this (just digit count + leading digit), so there's no
  // reason to wait for submit to tell the registrant their number looks
  // wrong. There's no duplicate-phone restriction for this programme
  // (unlike Hithachintak's own form), so this is purely format
  // feedback, same as there too. ----
  function checkPhoneFormat(){
    var digits = memberPhone.value.replace(/\D/g, '');
    memberPhone.classList.remove('field-invalid');
    phoneNote.textContent = '';
    phoneNote.classList.remove('field-error-note');
    if (!digits) { return; }
    if (digits.length !== 10 || !/^[6-9]/.test(digits)) {
      memberPhone.classList.add('field-invalid');
      phoneNote.textContent = 'Enter a valid 10-digit mobile number.';
      phoneNote.classList.add('field-error-note');
    }
  }
  memberPhone.addEventListener('blur', checkPhoneFormat);
  memberPhone.addEventListener('input', function(){
    memberPhone.classList.remove('field-invalid');
    phoneNote.textContent = '';
    phoneNote.classList.remove('field-error-note');
  });

  <?php if ($programme['pan_threshold'] !== null): ?>
  // ---- PAN becomes required once the entered amount exceeds this
  // programme's own configured threshold (Masters → Programmes,
  // pan_threshold) — same rule PublicReferralController::storeProgramme()
  // enforces server-side; this is purely the live, client-side mirror of
  // it, same pattern as the admin New Enrolment form's own PAN toggle. ----
  var PAN_THRESHOLD = <?= (float) $programme['pan_threshold'] ?>;
  var PROGRAMME_RATE = <?= (float) ($programme['rate'] ?? 0) ?>;
  var PROGRAMME_MODE = <?= json_encode($programme['mode']) ?>;
  var panField = document.getElementById('panField');
  var memberPan = document.getElementById('memberPan');
  function updatePanRequirement(){
    var amt = parseFloat(amountInput.value) || 0;
    if (PROGRAMME_MODE === 'min') { amt = Math.max(amt, PROGRAMME_RATE); }
    var required = amt > PAN_THRESHOLD;
    panField.style.display = required ? '' : 'none';
    memberPan.required = required;
    if (!required) { memberPan.classList.remove('field-invalid'); }
  }
  amountInput.addEventListener('input', updatePanRequirement);
  updatePanRequirement();
  <?php endif; ?>

  <?php if (! empty($programme['supports_family_members'])): ?>
  var familyList = document.getElementById('familyList');
  var addFamilyBtn = document.getElementById('addFamilyBtn');
  var familyMembersNote = document.getElementById('familyMembersNote');

  function familyCount(){ return familyList.children.length; }

  function updateFamilyNote(){
    var count = familyCount();
    addFamilyBtn.disabled = count >= MAX_FAMILY_MEMBERS;
    addFamilyBtn.style.display = count >= MAX_FAMILY_MEMBERS ? 'none' : '';
    familyMembersNote.textContent = 'Up to ' + MAX_FAMILY_MEMBERS + ' additional family members.' + (count >= MAX_FAMILY_MEMBERS ? ' Maximum reached.' : '');
  }

  function createFamilyRow(){
    var row = document.createElement('div');
    row.className = 'family-row';
    row.style.cssText = 'position:relative;border:1px solid var(--border);border-radius:10px;padding:10px 34px 10px 10px;margin-bottom:8px;background:var(--surface-alt)';
    row.innerHTML = '<div class="form-grid-tight">' +
      '<div><label class="f-label-sm">Full name <span class="required-mark">*</span></label>' +
        '<input class="f-input family-first-name" required></div>' +
      '<div><label class="f-label-sm">Age / DOB <span class="required-mark">*</span></label>' +
        '<input class="f-input family-age" required></div>' +
      '<div><label class="f-label-sm">Gender <span class="required-mark">*</span></label>' +
        '<select class="f-input family-gender-select">' +
          '<option value="Male">Male</option><option value="Female">Female</option><option value="Other">Other</option>' +
        '</select></div>' +
      '<div><label class="f-label-sm">Profession</label>' +
        '<select class="f-input family-profession-select"><option value="">— Profession —</option>' +
          PROFESSIONS.map(function(p){
            var safe = p.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
            return '<option value="' + safe + '">' + safe + '</option>';
          }).join('') +
        '</select>' +
        '<input class="f-input family-profession-other" style="display:none;margin-top:6px" placeholder="Please specify">' +
        '<input type="hidden" class="family-profession-value"></div>' +
      '<div><label class="f-label-sm">Contact number</label><input class="f-input family-contact" inputmode="tel"></div>' +
      '</div>' +
      '<button type="button" class="btn btn-ghost btn-sm remove-family" style="position:absolute;top:6px;right:6px;color:var(--red-600)">✕</button>';

    row.querySelector('.remove-family').addEventListener('click', function(){
      row.remove();
      updateFamilyNote();
    });
    row.addEventListener('input', updateFamilyNote);

    wireProfession(
      row.querySelector('.family-profession-select'),
      row.querySelector('.family-profession-other'),
      row.querySelector('.family-profession-value')
    );

    familyList.appendChild(row);
    updateFamilyNote();
  }

  addFamilyBtn.addEventListener('click', function(){
    if (familyCount() >= MAX_FAMILY_MEMBERS) { return; }
    createFamilyRow();
  });

  updateFamilyNote();
  <?php endif; ?>

  function parsedAgeYears(value){
    value = (value || '').trim();
    if (!value) { return null; }
    if (/^\d{1,3}$/.test(value)) {
      var plain = parseInt(value, 10);
      return plain <= 130 ? plain : null;
    }
    var formats = [
      { re: /^(\d{2})-(\d{2})-(\d{4})$/, order: ['d', 'm', 'y'] },
      { re: /^(\d{2})\/(\d{2})\/(\d{4})$/, order: ['d', 'm', 'y'] },
      { re: /^(\d{4})-(\d{2})-(\d{2})$/, order: ['y', 'm', 'd'] },
      { re: /^(\d{2})\.(\d{2})\.(\d{4})$/, order: ['d', 'm', 'y'] }
    ];
    for (var i = 0; i < formats.length; i++) {
      var m = value.match(formats[i].re);
      if (!m) { continue; }
      var parts = {};
      for (var j = 0; j < 3; j++) { parts[formats[i].order[j]] = parseInt(m[j + 1], 10); }
      var d = parts.d, mo = parts.m, y = parts.y;
      if (mo < 1 || mo > 12 || d < 1 || d > 31) { continue; }
      var dob = new Date(y, mo - 1, d);
      if (dob.getFullYear() !== y || dob.getMonth() !== mo - 1 || dob.getDate() !== d) { continue; }
      var today = new Date();
      today.setHours(0, 0, 0, 0);
      if (dob > today) { continue; }
      var age = today.getFullYear() - dob.getFullYear();
      var hadBirthdayThisYear = (today.getMonth() > dob.getMonth()) || (today.getMonth() === dob.getMonth() && today.getDate() >= dob.getDate());
      if (!hadBirthdayThisYear) { age--; }
      if (age > 130) { continue; }
      return age;
    }
    return null;
  }
  // When this programme has no minimum age (MIN_AGE === 0), this is just
  // "is it a parseable age/DOB at all" — no floor enforced, same
  // convention as EnrolmentController::prepareEnrolmentData() server-side.
  function ageMeetsMinimum(value){
    var age = parsedAgeYears(value);
    return age !== null && age >= MIN_AGE;
  }

  form.addEventListener('submit', function(e){
    var errors = [];
    var firstBad = null;

    function markRequired(el, label){
      el.classList.remove('field-invalid');
      if (!el.value || !el.value.trim()) {
        errors.push(label + ' is required.');
        el.classList.add('field-invalid');
        if (!firstBad) { firstBad = el; }
        return false;
      }
      return true;
    }

    // Location selects are plain <select> elements, and the form uses
    // novalidate (this handler is the only validation that runs) — their
    // own `required` attribute alone wouldn't block submission, so each
    // mandatory one is checked explicitly here too.
    <?php if (in_array($locationPicker['type'], ['cascade', 'prant'], true)): ?>
    markRequired(document.getElementById('prantSelect'), 'Prant');
    markRequired(document.getElementById('jilaSelect'), 'Jila');
    markRequired(document.getElementById('prakhandSelect'), 'Prakhand');
    <?php elseif ($locationPicker['type'] === 'jila'): ?>
    markRequired(document.getElementById('jilaTopSelect'), 'Jila');
    markRequired(document.getElementById('prakhandSelect'), 'Prakhand');
    <?php elseif ($locationPicker['type'] === 'prakhand'): ?>
    markRequired(document.getElementById('prakhandTopSelect'), 'Prakhand');
    <?php endif; ?>

    markRequired(memberFirstName, 'Full name');
    if (markRequired(ageOrDob, 'Age / Date of birth') && MIN_AGE > 0 && !ageMeetsMinimum(ageOrDob.value)) {
      errors.push('Must be at least ' + MIN_AGE + ' years old — enter a valid age or date of birth.');
      ageOrDob.classList.add('field-invalid');
      if (!firstBad) { firstBad = ageOrDob; }
    }
    if (markRequired(memberPhone, 'Mobile number')) {
      var digits = memberPhone.value.replace(/\D/g, '');
      if (digits.length !== 10) {
        errors.push('Mobile number must be exactly 10 digits.');
        memberPhone.classList.add('field-invalid');
        if (!firstBad) { firstBad = memberPhone; }
      }
    }
    if (markRequired(amountInput, 'Amount') && parseFloat(amountInput.value) <= 0) {
      errors.push('Amount must be greater than zero.');
      amountInput.classList.add('field-invalid');
      if (!firstBad) { firstBad = amountInput; }
    }
    <?php if ($programme['pan_threshold'] !== null): ?>
    if (memberPan.required) {
      var panVal = memberPan.value.trim().toUpperCase();
      if (!/^[A-Z]{5}[0-9]{4}[A-Z]$/.test(panVal)) {
        errors.push('A valid PAN is required for this amount.');
        memberPan.classList.add('field-invalid');
        if (!firstBad) { firstBad = memberPan; }
      } else {
        memberPan.classList.remove('field-invalid');
      }
    }
    <?php endif; ?>

    <?php if (! empty($programme['supports_family_members'])): ?>
    document.querySelectorAll('.family-row').forEach(function(row, idx){
      var fn = row.querySelector('.family-first-name');
      var age = row.querySelector('.family-age');
      fn.classList.remove('field-invalid');
      age.classList.remove('field-invalid');
      if (!fn.value.trim()) {
        errors.push('Family member ' + (idx + 1) + ': full name is required.');
        fn.classList.add('field-invalid');
        if (!firstBad) { firstBad = fn; }
      }
      if (!age.value.trim()) {
        errors.push('Family member ' + (idx + 1) + ': age / DOB is required.');
        age.classList.add('field-invalid');
        if (!firstBad) { firstBad = age; }
      } else if (MIN_AGE > 0 && !ageMeetsMinimum(age.value)) {
        errors.push('Family member ' + (idx + 1) + ': must be at least ' + MIN_AGE + ' years old.');
        age.classList.add('field-invalid');
        if (!firstBad) { firstBad = age; }
      }
    });
    <?php endif; ?>

    if (errors.length) {
      e.preventDefault();
      alert(errors.join('\n'));
      if (firstBad) { firstBad.focus(); }
      return;
    }

    <?php if (! empty($programme['supports_family_members'])): ?>
    // Move each family row's values into real hidden inputs the server
    // expects (family_first_name[], etc. — same names EnrolmentService::
    // start() already parses for the admin form) right before submit.
    document.querySelectorAll('.family-row').forEach(function(row){
      var map = [
        ['family-first-name', 'family_first_name[]'],
        ['family-age', 'family_age[]'],
        ['family-gender-select', 'family_gender[]'],
        ['family-profession-value', 'family_profession[]'],
        ['family-contact', 'family_contact[]']
      ];
      map.forEach(function(pair){
        var el = row.querySelector('.' + pair[0]);
        var hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = pair[1];
        hidden.value = el.value;
        form.appendChild(hidden);
      });
    });
    <?php endif; ?>
  });
})();
</script>
<?php endif; ?>

<?= $this->endSection() ?>
