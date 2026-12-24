<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>

<div class="page-header">
  <div>
    <div class="page-title"><?= esc($forceSelf ? 'Complete Your Own Hithachintak Enrolment' : $t['enrolTitle']) ?></div>
    <div class="page-desc"><?= esc($t['pageDesc']) ?></div>
  </div>
  <div class="header-actions">
    <span class="panel-note" id="autosaveNote"></span>
    <a class="btn btn-ghost btn-sm" href="<?= site_url('admin/enrolments') ?>"><?= esc($t['cancelWord']) ?></a>
  </div>
</div>

<?php if ($forceSelf): ?>
  <div class="flash flash-info">
    Before enrolling anyone else, complete your own Hithachintak registration — First name and Mobile number below are your own account's and can't be changed here.
  </div>
<?php endif; ?>

<div class="panel">
  <form action="<?= site_url('admin/enrolments') ?>" method="post" id="enrolForm" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="draft_id" id="draftIdInput" value="<?= esc($resumeDraftId ?? '') ?>">

    <div class="form-grid">
      <?php if ($lockedLocation): ?>
        <div class="field" style="grid-column:1/-1">
          <label class="f-label"><?= esc($t['yourAssignedLocation']) ?></label>
          <div class="f-input" style="background:var(--surface-alt);color:var(--ink-soft);cursor:not-allowed">
            <?= esc(trim(
              $lockedLocation['prant']['name']
              . ($lockedLocation['jila'] ? ' · ' . $lockedLocation['jila']['name'] : '')
              . ($lockedLocation['prakhand'] ? ' · ' . $lockedLocation['prakhand']['name'] : '')
            )) ?>
          </div>
          <div style="font-size:11px;color:var(--ink-faint);margin-top:3px"><?= esc($t['yourAssignedLocation']) ?> — <?= esc($t['contactAdminToChange']) ?></div>
          <input type="hidden" name="prant_id" id="lockedPrantId" value="<?= $lockedLocation['prant']['id'] ?>">
          <?php if ($lockedLocation['jila']): ?><input type="hidden" name="jila_id" value="<?= $lockedLocation['jila']['id'] ?>"><?php endif; ?>
          <?php if ($lockedLocation['prakhand']): ?><input type="hidden" name="prakhand_id" value="<?= $lockedLocation['prakhand']['id'] ?>"><?php endif; ?>
        </div>
      <?php else: ?>
        <div class="field">
          <label class="f-label"><?= esc($t['prant']) ?></label>
          <select class="f-input" name="prant_id" id="prantSelect" required
          data-default-prant="<?= esc($locationDefault['prant_id'] ?? '') ?>">
            <option value=""><?= esc($t['prant']) ?>…</option>
            <?php foreach ($prants as $p): ?>
              <option value="<?= $p['id'] ?>"><?= esc($p['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label class="f-label"><?= esc($t['jila']) ?></label>
          <select class="f-input" name="jila_id" id="jilaSelect"
          data-default-jila="<?= esc($locationDefault['jila_id'] ?? '') ?>"><option value="">—</option></select>
        </div>
        <div class="field" style="grid-column:1/-1">
          <label class="f-label"><?= esc($t['prakhand']) ?></label>
          <select class="f-input" name="prakhand_id" id="prakhandSelect"
          data-default-prakhand="<?= esc($locationDefault['prakhand_id'] ?? '') ?>"><option value="">—</option></select>
        </div>
      <?php endif; ?>
    </div>

    <?php
      // A quick-launch link (PWA shortcut, the Karyakarta home button) can
      // pass ?programme= to pre-pick a chip other than the first.
      $selectedProgrammeCode = $preselectProgramme && in_array($preselectProgramme, array_column($programmes, 'code'), true)
        ? $preselectProgramme
        : ($programmes[0]['code'] ?? null);
    ?>
    <div class="section-label" style="margin:16px 0 10px;font-size:11px;font-weight:800;color:var(--blue-700);text-transform:uppercase"><?= esc($t['programme']) ?></div>
    <div class="chip-row" id="programmeChips">
      <?php foreach ($programmes as $p): ?>
        <?php $isSelected = $p['code'] === $selectedProgrammeCode; ?>
        <label class="chip <?= $isSelected ? 'selected' : '' ?>" data-code="<?= esc($p['code']) ?>" data-recurring="<?= $p['is_recurring'] ? '1' : '0' ?>" data-min-amount="<?= esc($p['rate'] ?? '0') ?>" data-min-age="<?= esc($p['min_age'] ?? '') ?>" data-supports-family="<?= ! empty($p['supports_family_members']) ? '1' : '0' ?>" data-pan-threshold="<?= esc($p['pan_threshold'] ?? '') ?>" data-supports-cheque="<?= ! empty($p['supports_cheque']) ? '1' : '0' ?>" data-requires-age="<?= ($p['requires_age'] ?? 1) ? '1' : '0' ?>" data-requires-gender="<?= ($p['requires_gender'] ?? 1) ? '1' : '0' ?>">
          <input type="radio" name="programme_code" value="<?= esc($p['code']) ?>" style="display:none" <?= $isSelected ? 'checked' : '' ?>>
          <?= esc($p['name']) ?><?= $p['mode'] === 'min' ? ' (min ' . fmt_rupees($p['rate']) . ($p['is_recurring'] ? '/month' : '') . ')' : '' ?>
        </label>
      <?php endforeach; ?>
    </div>

    <div class="section-label" style="margin:16px 0 10px;font-size:11px;font-weight:800;color:var(--blue-700);text-transform:uppercase"><?= esc($t['paymentMode']) ?></div>
    <div class="chip-row" id="paymentModeChips">
      <label class="chip selected" data-mode="online">
        <input type="radio" name="payment_mode" value="online" style="display:none" checked>
        <?= esc($t['online']) ?>
      </label>
      <label class="chip" id="cashModeChip" data-mode="cash">
        <input type="radio" name="payment_mode" value="cash" style="display:none">
        <?= esc($t['cash']) ?>
      </label>
      <label class="chip" id="chequeModeChip" data-mode="cheque" style="display:none">
        <input type="radio" name="payment_mode" value="cheque" style="display:none">
        Cheque
      </label>
    </div>
    <div style="font-size:11px;color:var(--ink-faint);margin-top:6px" id="paymentModeHelp"></div>

    <div id="chequeFields" class="form-grid" style="display:none;margin-top:10px">
      <div class="field">
        <label class="f-label">Cheque number <span class="required-mark">*</span></label>
        <input class="f-input" id="chequeNumber" name="cheque_number" maxlength="30">
      </div>
      <div class="field">
        <label class="f-label">Bank name <span class="required-mark">*</span></label>
        <input class="f-input" id="chequeBankName" name="cheque_bank_name" maxlength="100">
      </div>
      <div class="field">
        <label class="f-label">Branch <span class="required-mark">*</span></label>
        <input class="f-input" id="chequeBranch" name="cheque_branch" maxlength="100">
      </div>
      <div class="field">
        <label class="f-label">Cheque date <span class="required-mark">*</span></label>
        <input class="f-input" type="date" id="chequeDate" name="cheque_date">
      </div>
    </div>

    <div class="section-label" style="margin:16px 0 10px;font-size:11px;font-weight:800;color:var(--blue-700);text-transform:uppercase"><?= esc($t['memberDetails']) ?></div>
    <div class="form-grid">
      <div class="field">
        <label class="f-label"><?= esc($t['fullName']) ?> <span class="required-mark">*</span></label>
        <input class="f-input" id="memberFirstName" name="member_first_name"
          value="<?= esc($forceSelf ? $selfFullName : (old('member_first_name') ?? '')) ?>"
          placeholder="<?= esc($t['fullName']) ?>" required <?= $forceSelf ? 'readonly' : '' ?>>
        <?php if ($forceSelf): ?><div class="field-note">From your account</div><?php endif; ?>
      </div>
      <input type="hidden" id="memberLastName" name="member_last_name" value="<?= esc(old('member_last_name') ?? '') ?>">
      <div class="field" id="ageField">
        <label class="f-label"><?= esc($t['ageOrDobLabel']) ?> <span class="required-mark">*</span></label>
        <input class="f-input" id="ageOrDob" name="age_or_dob" value="<?= esc(old('age_or_dob') ?? '') ?>" placeholder="<?= esc($t['agePlaceholder']) ?>" required>
        <div style="font-size:11px;color:var(--ink-faint);margin-top:3px" id="ageHelp"></div>
      </div>
     <div class="field" id="genderField">
        <label class="f-label"><?= esc($t['gender']) ?> <span class="required-mark">*</span></label>
        <select class="f-input" id="genderSelect" name="gender" required>
          <option value="" <?= old('gender') === '' ? 'selected' : '' ?>>— <?= esc($t['gender']) ?> —</option>
          <option value="Male" <?= old('gender') === 'Male' ? 'selected' : '' ?>><?= esc($t['male']) ?></option>
          <option value="Female" <?= old('gender') === 'Female' ? 'selected' : '' ?>><?= esc($t['female']) ?></option>
          <option value="Other" <?= old('gender') === 'Other' ? 'selected' : '' ?>><?= esc($t['other']) ?></option>
        </select>
      </div>
      <div class="field">
        <label class="f-label"><?= esc($t['professionLabel']) ?></label>
        <select class="f-input" id="professionSelect">
          <option value="">— <?= esc($t['professionLabel']) ?> —</option>
          <?php foreach ($professions as $p): ?>
            <option value="<?= esc($p) ?>"><?= esc($p) ?></option>
          <?php endforeach; ?>
        </select>
        <input class="f-input" id="professionOther" style="display:none;margin-top:6px" placeholder="Please specify">
        <input type="hidden" name="profession" id="professionValue" value="<?= esc(old('profession') ?? '') ?>">
      </div>
      <div class="field">
        <label class="f-label"><?= esc($t['phoneNumber']) ?> <span class="required-mark">*</span></label>
        <input class="f-input" id="memberPhone" name="member_phone"
          value="<?= esc($forceSelf ? $selfPhone : (old('member_phone') ?? '')) ?>"
          inputmode="numeric" maxlength="10" placeholder="<?= esc($t['phoneHelp']) ?>" required <?= $forceSelf ? 'readonly' : '' ?>>
        <div class="field-note" id="phoneNote"><?= $forceSelf ? 'From your account' : '' ?></div>
      </div>
      <div class="field">
        <label class="f-label"><?= esc($t['email']) ?></label>
        <input class="f-input" id="emailInput" type="email" name="email" value="<?= esc(old('email') ?? '') ?>" placeholder="<?= esc($t['emailHelp']) ?>">
      </div>
      <div class="field" id="panField" style="display:none">
        <label class="f-label">PAN <span class="required-mark" id="panRequiredMark">*</span></label>
        <input class="f-input" name="member_pan" id="memberPan" value="<?= esc(old('member_pan') ?? '') ?>" maxlength="10" placeholder="AAAAA9999A" style="text-transform:uppercase">
        <div style="font-size:11px;color:var(--ink-faint);margin-top:3px" id="panHelpNote"><?= esc($t['panRequiredNote']) ?></div>
      </div>
      <div class="field" style="grid-column:1/-1">
        <label class="f-label"><?= esc($t['address'] ?? 'Address') ?> <span class="required-mark">*</span></label>
        <textarea class="f-input" id="addressInput" name="address" rows="2" placeholder="<?= esc($t['address'] ?? 'Address') ?>" required><?= esc(old('address') ?? '') ?></textarea>
      </div>
      <div class="field">
        <label class="f-label"><?= esc($t['pincode']) ?></label>
        <input class="f-input" id="pincodeInput" name="pincode" value="<?= esc(old('pincode') ?? '') ?>" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="<?= esc($t['pincodeHelp']) ?>">
      </div>
    </div>

    <div id="familySection">
      <div class="section-label" style="margin:16px 0 10px;font-size:11px;font-weight:800;color:var(--blue-700);text-transform:uppercase"><?= esc($t['addFamily']) ?></div>
      <div style="font-size:11px;color:var(--ink-faint);margin-bottom:8px" id="familyMembersNote"></div>
      <div id="familyList"></div>
      <button type="button" class="btn btn-ghost btn-sm" id="addFamilyBtn" style="background:var(--blue-100);color:var(--blue-700)"><?= esc($t['addPerson']) ?></button>
    </div>

    <div style="display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:12px;margin-top:20px;padding-top:16px;border-top:1px solid var(--border-soft)">
      <div>
        <div class="f-label" style="margin-bottom:2px" id="amountLabel"><?= esc($t['amount']) ?></div>
        <input class="f-input" type="number" name="amount" id="amountInput" min="0" step="1" style="width:130px;font-weight:800;font-size:16px" placeholder="0" required>
        <div style="font-size:11px;color:var(--ink-faint);margin-top:3px" id="amountHelp"></div>
      </div>
      <button type="submit" class="btn btn-primary" id="submitBtn" style="flex:1;min-width:160px"><?= esc($t['continueWord']) ?></button>
    </div>
  </form>
</div>

<script <?= csp_script_nonce() ?>>
(function(){
  var T_AMOUNT = <?= json_encode($t['amount']) ?>;
  var T_CONTINUE = <?= json_encode($t['continueWord']) ?>;
  var T_CONTINUE_TO_PAYMENT = <?= json_encode($t['continueToPayment']) ?>;
  var T_ONLINE_HELP = <?= json_encode($t['onlineHelp']) ?>;
  var T_CASH_HELP = <?= json_encode($t['cashHelp']) ?>;
  var T_UP_TO = <?= json_encode($t['upToWord']) ?>;
  var T_ADDITIONAL_FAMILY_SUFFIX = <?= json_encode($t['additionalFamilyMembersSuffix']) ?>;
  var T_MAXIMUM_REACHED = <?= json_encode($t['maximumReached']) ?>;
  var T_MONTHLY_AMOUNT_PAYABLE = <?= json_encode($t['monthlyAmountPayable']) ?>;
  var T_MINIMUM = <?= json_encode($t['minimumWord']) ?>;
  var T_MAXIMUM = <?= json_encode($t['maximumWord']) ?>;
  var T_PER_MONTH_AUTOPAY = <?= json_encode($t['perMonthAutopay']) ?>;
  var T_FIRST_NAME = <?= json_encode($t['fullName']) ?>;
  var T_LAST_NAME = <?= json_encode($t['lastName']) ?>;
  var T_AGE_PLACEHOLDER = <?= json_encode($t['agePlaceholder']) ?>;
  var T_PROFESSION = <?= json_encode($t['professionLabel']) ?>;
  var T_CONTACT_NUMBER = <?= json_encode($t['contactNumber']) ?>;
  var T_HEAD_OF_FAMILY = <?= json_encode($t['headOfFamily']) ?>;
  var T_ADDITIONAL_MEMBER = <?= json_encode($t['additionalMember']) ?>;
  var T_ADDITIONAL_MEMBERS = <?= json_encode($t['additionalMembers']) ?>;
  var PROFESSIONS = <?= json_encode($professions) ?>;
  var RESUME_DRAFT = <?= json_encode($resumeDraft) ?>;
  var RESUME_DRAFT_ID = <?= json_encode($resumeDraftId) ?>;
  var FORCE_SELF = <?= json_encode($forceSelf) ?>;
  var GENDER_OPTIONS = <?= json_encode([
    'Male' => $t['male'],
    'Female' => $t['female'],
    'Other' => $t['other'],
  ]) ?>;
  var T_GENDER = <?= json_encode($t['gender']) ?>;
  // Hithachintak: ₹{rate} per person (head of family + each additional
  // member), capped at 9 additional members — a pricing model unique to
  // this one programme, still hardcoded to data-code === 'hc' below.
  // Autopay: bounded between the programme's own minimum and this hard
  // monthly ceiling. Minimum age, family-member support and the PAN
  // amount-threshold are all configurable per programme instead (Masters
  // → Programmes → Edit) — read from each chip's own data-min-age/
  // data-supports-family/data-pan-threshold, not fixed constants.
  var MAX_FAMILY_MEMBERS = 9;
  var AUTOPAY_MAX_AMOUNT = 5000;

  var form = document.getElementById('enrolForm');
  var draftIdInput = document.getElementById('draftIdInput');
  var autosaveNote = document.getElementById('autosaveNote');
  var familySection = document.getElementById('familySection');
  var panField = document.getElementById('panField');
  var panRequiredMark = document.getElementById('panRequiredMark');
  var panHelpNote = document.getElementById('panHelpNote');
  var memberPan = document.getElementById('memberPan');
  var memberFirstName = document.getElementById('memberFirstName');
  var memberLastName = document.getElementById('memberLastName');
  var ageOrDob = document.getElementById('ageOrDob');
  var ageHelp = document.getElementById('ageHelp');
  var ageField = document.getElementById('ageField');
  var genderField = document.getElementById('genderField');
  var memberPhone = document.getElementById('memberPhone');
  var phoneNote = document.getElementById('phoneNote');
  var emailInput = document.getElementById('emailInput');
  var addressInput = document.getElementById('addressInput');
  var pincodeInput = document.getElementById('pincodeInput');
  var professionSelect = document.getElementById('professionSelect');
  var professionOther = document.getElementById('professionOther');
  var professionValue = document.getElementById('professionValue');
  var amountInput = document.getElementById('amountInput');
  var amountLabel = document.getElementById('amountLabel');
  var amountHelp = document.getElementById('amountHelp');
  var submitBtn = document.getElementById('submitBtn');
  var familyList = document.getElementById('familyList');
  var familyMembersNote = document.getElementById('familyMembersNote');
  var addFamilyBtn = document.getElementById('addFamilyBtn');
  var paymentModeChips = document.querySelectorAll('#paymentModeChips .chip');
  var cashModeChip = document.getElementById('cashModeChip');
  var chequeModeChip = document.getElementById('chequeModeChip');
  var chequeFields = document.getElementById('chequeFields');
  var chequeNumber = document.getElementById('chequeNumber');
  var chequeBankName = document.getElementById('chequeBankName');
  var chequeBranch = document.getElementById('chequeBranch');
  var chequeDate = document.getElementById('chequeDate');
  var paymentModeHelp = document.getElementById('paymentModeHelp');
  var genderSelect = document.getElementById('genderSelect');

  // ---- Profession: preset dropdown, "Others" reveals a free-text field ----
  function wireProfession(selectEl, otherEl, hiddenEl){
    function sync(){
      if (selectEl.value === 'Others/अन्य') {
        otherEl.style.display = '';
        hiddenEl.value = otherEl.value;
      } else {
        otherEl.style.display = 'none';
        hiddenEl.value = selectEl.value;
      }
    }
    selectEl.addEventListener('change', function(){ sync(); scheduleAutosave(); });
    otherEl.addEventListener('input', function(){ hiddenEl.value = otherEl.value; scheduleAutosave(); });
    sync();
  }

  function setProfessionValue(selectEl, otherEl, hiddenEl, value){
    var isPreset = value && PROFESSIONS.indexOf(value) !== -1 && value !== 'Others/अन्य';
    if (value && !isPreset) {
      selectEl.value = 'Others/अन्य';
      otherEl.value = value;
    } else {
      selectEl.value = value || '';
      otherEl.value = '';
    }
    otherEl.style.display = selectEl.value === 'Others/अन्य' ? '' : 'none';
    hiddenEl.value = value || '';
  }

  wireProfession(professionSelect, professionOther, professionValue);
  if (professionValue.value) {
    setProfessionValue(professionSelect, professionOther, professionValue, professionValue.value);
  }

  function applyPaymentMode(mode){
    paymentModeHelp.textContent = mode === 'cash' ? T_CASH_HELP : (mode === 'cheque' ? 'Logged as an acknowledgement — the receipt is issued once the cheque clears.' : T_ONLINE_HELP);
    submitBtn.textContent = (mode === 'cash' || mode === 'cheque') ? T_CONTINUE : T_CONTINUE_TO_PAYMENT;
    chequeFields.style.display = mode === 'cheque' ? '' : 'none';
  }

  function selectPaymentMode(mode){
    paymentModeChips.forEach(function(c){ c.classList.remove('selected'); });
    var chip = document.querySelector('#paymentModeChips .chip[data-mode="' + mode + '"]');
    chip.classList.add('selected');
    chip.querySelector('input').checked = true;
    applyPaymentMode(mode);
  }

  paymentModeChips.forEach(function(chip){
    chip.addEventListener('click', function(){
      if (chip.classList.contains('disabled')) { return; }
      selectPaymentMode(chip.dataset.mode);
      scheduleAutosave();
    });
  });

  applyPaymentMode('online');

  function familyCount(){
    return familyList.children.length;
  }

  function isHcSelected(){
    var chip = document.querySelector('#programmeChips .chip.selected');
    return !!chip && chip.dataset.code === 'hc';
  }

  // Hithachintak charges per person — the head of family plus each
  // additional member — at the programme's own rate, capped at
  // MAX_FAMILY_MEMBERS additional members. Recomputed on every add/remove
  // and kept read-only so it can't drift from the actual family list.
  function updateFamilyDependentUI(){
    var chip = document.querySelector('#programmeChips .chip.selected');
    var isHc = chip && chip.dataset.code === 'hc';
    var count = familyCount();

    addFamilyBtn.disabled = count >= MAX_FAMILY_MEMBERS;
    addFamilyBtn.style.display = count >= MAX_FAMILY_MEMBERS ? 'none' : '';
    familyMembersNote.textContent = T_UP_TO + ' ' + MAX_FAMILY_MEMBERS + ' ' + T_ADDITIONAL_FAMILY_SUFFIX
      + (count >= MAX_FAMILY_MEMBERS ? ' ' + T_MAXIMUM_REACHED : '');

    if (!isHc) { return; }

    var rate = parseFloat(chip.dataset.minAmount || '0');
    var total = rate * (1 + count);
    amountInput.value = total;
    amountHelp.textContent = '₹' + rate + ' × (1 ' + T_HEAD_OF_FAMILY + ' + ' + count + ' ' + (count === 1 ? T_ADDITIONAL_MEMBER : T_ADDITIONAL_MEMBERS) + ') = ₹' + total + '.';
  }

  // ---- PAN: required once the amount exceeds this programme's own
  // configured pan_threshold (blank/missing = never collected at all) —
  // mirrors EnrolmentController::prepareEnrolmentData()'s own rule, which
  // is the authoritative check this only anticipates for instant
  // feedback. A recurring Autopay programme reaches "always required"
  // the same way (its threshold set to 0, so every real amount is > 0),
  // but the field itself still stays visible-but-optional below that,
  // for any programme a donor might want to give PAN on voluntarily. ----
  function updatePanRequirement(){
    var chip = document.querySelector('#programmeChips .chip.selected');
    if (!chip) { return; }
    var isHc = chip.dataset.code === 'hc';
    var panThresholdRaw = chip.dataset.panThreshold;
    var amount = parseFloat(amountInput.value || '0');
    var collectsPan = !isHc && panThresholdRaw !== '';
    var required = collectsPan && amount > parseFloat(panThresholdRaw);

    panField.style.display = collectsPan ? '' : 'none';
    memberPan.required = required;
    panRequiredMark.style.display = required ? '' : 'none';
    panHelpNote.style.display = required ? '' : 'none';
    if (isHc) { memberPan.value = ''; }
  }

  function applyProgramme(chip){
    var recurring = chip.dataset.recurring === '1';
    var isHc = chip.dataset.code === 'hc';
    var minAmount = chip.dataset.minAmount || '0';
    var supportsFamily = chip.dataset.supportsFamily === '1';
    var minAge = chip.dataset.minAge ? parseInt(chip.dataset.minAge, 10) : 0;
    var supportsCheque = chip.dataset.supportsCheque === '1';

    updatePanRequirement();

    // A recurring Autopay mandate is always set up online — there's no
    // such thing as cash-collecting a monthly mandate (or writing a
    // cheque for one — see store()'s own ! $programme['is_recurring']
    // guard, which cheque now shares with cash).
    cashModeChip.classList.toggle('disabled', recurring);
    cashModeChip.style.opacity = recurring ? '0.4' : '';
    cashModeChip.style.pointerEvents = recurring ? 'none' : '';

    // Cheque is a per-programme option (Masters → Programmes → Edit,
    // supports_cheque) — hidden entirely, not just disabled, for a
    // programme that doesn't offer it at all (unlike cash, which every
    // non-recurring programme accepts).
    var chequeAvailable = supportsCheque && ! recurring;
    chequeModeChip.style.display = chequeAvailable ? '' : 'none';
    if (!chequeAvailable && chequeModeChip.classList.contains('selected')) { selectPaymentMode('online'); }
    if (recurring) { selectPaymentMode('online'); }

    // Family members and the minimum-age floor are both configurable per
    // programme now (Masters → Programmes → Edit) — a programme that
    // doesn't support family members hides the section entirely (the
    // server drops anything submitted there regardless, but there's no
    // reason to show it), and a zero/blank minimum age drops the floor
    // down to "just required", same relaxation EnrolmentController::
    // prepareEnrolmentData() applies.
    familySection.style.display = supportsFamily ? '' : 'none';
    ageHelp.textContent = minAge > 0 ? ('Must be at least ' + minAge + ' years old.') : '';

    // Age/DOB and Gender are both configurable per programme too (Masters
    // → Programmes → Edit, requires_age/requires_gender) — a programme
    // that doesn't collect one hides the field entirely and drops the
    // required attribute (the server drops anything submitted here
    // regardless — see EnrolmentController::prepareEnrolmentData()).
    var requiresAge = chip.dataset.requiresAge !== '0';
    ageField.style.display = requiresAge ? '' : 'none';
    ageOrDob.required = requiresAge;
    if (!requiresAge) { ageOrDob.value = ''; }

    var requiresGender = chip.dataset.requiresGender !== '0';
    genderField.style.display = requiresGender ? '' : 'none';
    genderSelect.required = requiresGender;
    if (!requiresGender) { genderSelect.value = ''; }

    if (isHc) {
      amountInput.readOnly = true;
      amountInput.min = minAmount;
      amountInput.removeAttribute('max');
      amountLabel.textContent = T_AMOUNT;
      updateFamilyDependentUI();
    } else if (recurring) {
      amountInput.readOnly = false;
      amountInput.min = minAmount;
      amountInput.max = AUTOPAY_MAX_AMOUNT;
      amountInput.placeholder = minAmount;
      amountLabel.textContent = T_MONTHLY_AMOUNT_PAYABLE;
      amountHelp.textContent = T_MINIMUM + ' ₹' + minAmount + ', ' + T_MAXIMUM + ' ₹' + AUTOPAY_MAX_AMOUNT + ' ' + T_PER_MONTH_AUTOPAY;
    } else {
      amountInput.readOnly = false;
      amountInput.min = '0';
      amountInput.removeAttribute('max');
      amountInput.placeholder = '0';
      amountLabel.textContent = T_AMOUNT;
      amountHelp.textContent = '';
    }

    checkPhoneDuplicate();
  }

  amountInput.addEventListener('input', function(){
    var chip = document.querySelector('#programmeChips .chip.selected');
    if (chip && chip.dataset.recurring === '1' && amountInput.value !== '' && parseFloat(amountInput.value) > AUTOPAY_MAX_AMOUNT) {
      amountInput.value = AUTOPAY_MAX_AMOUNT;
    }
    updatePanRequirement();
  });

  document.querySelectorAll('#programmeChips .chip').forEach(function(chip){
    chip.addEventListener('click', function(){
      document.querySelectorAll('#programmeChips .chip').forEach(function(c){ c.classList.remove('selected'); });
      chip.classList.add('selected');
      chip.querySelector('input').checked = true;
      applyProgramme(chip);
      scheduleAutosave();
    });
  });

  memberPan.addEventListener('input', function(){
    memberPan.value = memberPan.value.toUpperCase();
  });

  applyProgramme(document.querySelector('#programmeChips .chip.selected'));

  var prant = document.getElementById('prantSelect');
  var jila = document.getElementById('jilaSelect');
  var prakhand = document.getElementById('prakhandSelect');

  function fillSelect(sel, items, labelKey){
    sel.innerHTML = '<option value="">—</option>';
    items.forEach(function(it){
      var opt = document.createElement('option');
      opt.value = it.id; opt.textContent = it.name;
      sel.appendChild(opt);
    });
  }

  function loadJilas(prantId){
    if (!jila) { return Promise.resolve(); }
    if (!prantId) { jila.innerHTML = '<option value="">—</option>'; return Promise.resolve(); }
    return fetch('<?= site_url('api/locations/jilas') ?>/' + prantId)
      .then(function(r){ return r.json(); })
      .then(function(items){ fillSelect(jila, items); });
  }

  function loadPrakhands(jilaId){
    if (!prakhand) { return Promise.resolve(); }
    if (!jilaId) { prakhand.innerHTML = '<option value="">—</option>'; return Promise.resolve(); }
    return fetch('<?= site_url('api/locations/prakhands') ?>/' + jilaId)
      .then(function(r){ return r.json(); })
      .then(function(items){ fillSelect(prakhand, items); });
  }

  if (prant) {
    // Free-choice location pickers (Admin-level users only) — a
    // Karyakarta's own assigned location is locked instead (see below).
    prant.addEventListener('change', function(){
      prakhand.innerHTML = '<option value="">—</option>';
      loadJilas(prant.value);
      scheduleAutosave();
    });

    jila.addEventListener('change', function(){
      loadPrakhands(jila.value);
      scheduleAutosave();
    });

    prakhand.addEventListener('change', scheduleAutosave);
  }

  function createFamilyRow(prefill){
    var row = document.createElement('div');
    row.className = 'family-row';
    row.style.cssText = 'position:relative;border:1px solid var(--border);border-radius:10px;padding:10px 34px 10px 10px;margin-bottom:8px;background:var(--surface-alt)';

    var professionOptions = PROFESSIONS.map(function(p){
      var safe = p.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
      return '<option value="' + safe + '">' + safe + '</option>';
    }).join('');

    row.innerHTML = '<div class="form-grid-tight">' +
      '<div><label class="f-label-sm">' + T_FIRST_NAME + ' <span class="required-mark">*</span></label>' +
        '<input class="f-input family-first-name" name="family_first_name[]" required></div>' +
        '<input type="hidden" class="family-last-name" name="family_last_name[]">' +
      '<div><label class="f-label-sm">' + T_AGE_PLACEHOLDER + ' <span class="required-mark">*</span></label>' +
        '<input class="f-input family-age" name="family_age[]" required></div>' +
        '<div><label class="f-label-sm">' + T_GENDER + ' <span class="required-mark">*</span></label>' +
        '<select class="f-input family-gender-select" name="family_gender[]">' +
          Object.entries(GENDER_OPTIONS).map(function(e){
            return '<option value="' + e[0] + '">' + e[1] + '</option>';
          }).join('') +
        '</select></div>' +
      '<div><label class="f-label-sm">' + T_PROFESSION + '</label>' +
        '<select class="f-input family-profession-select"><option value="">—</option>' + professionOptions + '</select>' +
        '<input class="f-input family-profession-other" style="display:none;margin-top:6px" placeholder="Please specify">' +
        '<input type="hidden" name="family_profession[]" class="family-profession-value"></div>' +
      '<div><label class="f-label-sm">' + T_CONTACT_NUMBER + '</label>' +
        '<input class="f-input family-contact" name="family_contact[]" inputmode="tel"></div>' +
      '</div>' +
      '<button type="button" class="btn btn-ghost btn-sm remove-family" style="position:absolute;top:6px;right:6px;color:var(--red-600)">✕</button>';

    row.querySelector('.remove-family').addEventListener('click', function(){
      row.remove();
      updateFamilyDependentUI();
      scheduleAutosave();
    });

    wireProfession(
      row.querySelector('.family-profession-select'),
      row.querySelector('.family-profession-other'),
      row.querySelector('.family-profession-value')
    );

    if (prefill) {
      row.querySelector('.family-first-name').value = prefill.first_name || '';
      row.querySelector('.family-last-name').value = prefill.last_name || '';
      row.querySelector('.family-age').value = prefill.age_or_dob || '';
      row.querySelector('.family-gender-select').value = prefill.gender || 'Male';
      row.querySelector('.family-contact').value = prefill.contact_number || '';
      setProfessionValue(
        row.querySelector('.family-profession-select'),
        row.querySelector('.family-profession-other'),
        row.querySelector('.family-profession-value'),
        prefill.profession || ''
      );
    }

    familyList.appendChild(row);
    updateFamilyDependentUI();
    return row;
  }

  addFamilyBtn.addEventListener('click', function(){
    if (familyCount() >= MAX_FAMILY_MEMBERS) { return; }
    createFamilyRow(null);
    scheduleAutosave();
  });

  updateFamilyDependentUI();

  // ---- Duplicate-phone check (Hithachintak primary member only) ----
  var phoneDuplicate = false;
  var phoneCheckSeq = 0;

  function checkPhoneDuplicate(){
    // A forced self-enrolment is always this account's own number —
    // resuming/retrying it is expected, not a duplicate, and the server
    // skips this check for the same reason (see store()).
    if (FORCE_SELF) { return; }

    var digits = memberPhone.value.replace(/\D/g, '');
    phoneDuplicate = false;
    phoneNote.textContent = '';
    phoneNote.classList.remove('field-error-note');
    memberPhone.classList.remove('field-invalid');
    if (digits.length !== 10 || !isHcSelected()) { return; }

    var seq = ++phoneCheckSeq;
    fetch('<?= site_url('api/members/check-hc-phone') ?>/' + digits)
      .then(function(r){ return r.json(); })
      .then(function(data){
        if (seq !== phoneCheckSeq) { return; }
        phoneDuplicate = !!data.registered;
        if (phoneDuplicate) {
         // phoneNote.textContent = 'This mobile number is already registered for Hithachintak.';
         phoneNote.textContent = 'Mobile number already in use, enter different number.';
          phoneNote.classList.add('field-error-note');
          memberPhone.classList.add('field-invalid');
        }
      })
      .catch(function(){ /* offline — server re-checks authoritatively on submit */ });
  }
  memberPhone.addEventListener('blur', checkPhoneDuplicate);
  memberPhone.addEventListener('input', function(){ phoneNote.textContent = ''; memberPhone.classList.remove('field-invalid'); });

    // ---- Minimum age: "Age / DOB" accepts either a plain age or a date of
  // birth in a few common formats — this mirrors AgeParser.php so the
  // instant client-side check and the server's authoritative one agree. ----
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
      if (dob.getFullYear() !== y || dob.getMonth() !== mo - 1 || dob.getDate() !== d) { continue; } // rejects e.g. 31 Feb, which Date() would silently roll into March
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
  function ageMeetsMinimum(value, minAge){
    var age = parsedAgeYears(value);
    return age !== null && age >= minAge;
  }

  // ---- Client-side validation: instant alert instead of a server round-trip ----
  function isFormValid(){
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

    markRequired(memberFirstName, T_FIRST_NAME);
    // The minimum age floor is configurable per programme (Masters →
    // Programmes → Edit) — every programme just needs the field filled
    // in regardless (see EnrolmentController::prepareEnrolmentData()'s
    // identical scoping).
    var selectedChip = document.querySelector('#programmeChips .chip.selected');
    var currentMinAge = selectedChip && selectedChip.dataset.minAge ? parseInt(selectedChip.dataset.minAge, 10) : 0;
    // Age/DOB is configurable per programme too (Masters → Programmes →
    // Edit, requires_age) — a programme that doesn't collect it isn't
    // checked here at all, same scoping as EnrolmentController::
    // prepareEnrolmentData().
    var currentRequiresAge = !selectedChip || selectedChip.dataset.requiresAge !== '0';
    if (currentRequiresAge) {
      if (markRequired(ageOrDob, T_AGE_PLACEHOLDER) && currentMinAge > 0 && !ageMeetsMinimum(ageOrDob.value, currentMinAge)) {
        errors.push('Must be at least ' + currentMinAge + ' years old — enter a valid age or date of birth.');
        ageOrDob.classList.add('field-invalid');
        if (!firstBad) { firstBad = ageOrDob; }
      }
    } else {
      ageOrDob.classList.remove('field-invalid');
    }
    markRequired(addressInput, 'Address');
    // markRequired(emailInput, 'Email');
    //markRequired(pincodeInput, 'PIN code');

    if (markRequired(memberPhone, 'Mobile number')) {
      var digits = memberPhone.value.replace(/\D/g, '');
      if (digits.length !== 10) {
        errors.push('Mobile number must be exactly 10 digits.');
        memberPhone.classList.add('field-invalid');
        if (!firstBad) { firstBad = memberPhone; }
      } else if (isHcSelected() && phoneDuplicate) {
        errors.push('This mobile number is already registered for Hithachintak.');
        if (!firstBad) { firstBad = memberPhone; }
      }
    }

    emailInput.classList.remove('field-invalid');
    if (emailInput.value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailInput.value)) {
      errors.push('Email address is not valid.');
      emailInput.classList.add('field-invalid');
      if (!firstBad) { firstBad = emailInput; }
    }

    if (panField.style.display !== 'none') {
      memberPan.classList.remove('field-invalid');
      var panValue = memberPan.value.trim().toUpperCase();
      // panField being visible now just means this programme collects PAN
      // at all (see updatePanRequirement()) — whether it's actually
      // mandatory for this amount is memberPan.required, set there too.
      if (memberPan.required && !panValue) {
        errors.push('PAN is required for this amount/programme.');
        memberPan.classList.add('field-invalid');
        if (!firstBad) { firstBad = memberPan; }
      } else if (panValue && !/^[A-Z]{5}[0-9]{4}[A-Z]$/.test(panValue)) {
        errors.push('Enter a valid PAN (format: AAAAA9999A).');
        memberPan.classList.add('field-invalid');
        if (!firstBad) { firstBad = memberPan; }
      }
    }

    var modeChip = document.querySelector('#paymentModeChips .chip.selected');
    if (modeChip && modeChip.dataset.mode === 'cheque') {
      markRequired(chequeNumber, 'Cheque number');
      markRequired(chequeBankName, 'Bank name');
      markRequired(chequeBranch, 'Branch');
      markRequired(chequeDate, 'Cheque date');
    }

    if (selectedChip && selectedChip.dataset.supportsFamily === '1') {
      document.querySelectorAll('.family-row').forEach(function(row, idx){
        var fn = row.querySelector('.family-first-name');
        var age = row.querySelector('.family-age');
        fn.classList.remove('field-invalid');
        age.classList.remove('field-invalid');
        if (!fn.value.trim()) {
          errors.push('Family member ' + (idx + 1) + ': ' + T_FIRST_NAME + ' is required.');
          fn.classList.add('field-invalid');
          if (!firstBad) { firstBad = fn; }
        }
        if (!age.value.trim()) {
          errors.push('Family member ' + (idx + 1) + ': ' + T_AGE_PLACEHOLDER + ' is required.');
          age.classList.add('field-invalid');
          if (!firstBad) { firstBad = age; }
        } else if (currentMinAge > 0 && !ageMeetsMinimum(age.value, currentMinAge)) {
          errors.push('Family member ' + (idx + 1) + ': must be at least ' + currentMinAge + ' years old — enter a valid age or date of birth.');
          age.classList.add('field-invalid');
          if (!firstBad) { firstBad = age; }
        }
      });
    }

    if (errors.length) {
      alert(errors.join('\n'));
      if (firstBad) { firstBad.focus(); }
      return false;
    }
    return true;
  }

  // ---- Autosave: localStorage only — no server round-trip at all. At
  // thousands of Karyakartas filling this form at once, even a throttled
  // sync adds up to a steady stream of writes; local storage costs the
  // database nothing and already covers the real failure mode this
  // protects against (this device's browser crashing or the tab getting
  // killed mid-entry). What it gives up: resuming the same draft on a
  // *different* device, or after this device's storage is cleared —
  // resuming on the same device/browser still works exactly as before. ----
  function uuid(){
    if (window.crypto && crypto.randomUUID) { return crypto.randomUUID(); }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c){
      var r = Math.random() * 16 | 0, v = c === 'x' ? r : (r & 0x3 | 0x8);
      return v.toString(16);
    });
  }

  function ensureDraftId(){
    if (!draftIdInput.value) { draftIdInput.value = uuid(); }
    return draftIdInput.value;
  }

  function collectFamilyState(){
    var out = [];
    document.querySelectorAll('.family-row').forEach(function(row){
      out.push({
        first_name: row.querySelector('.family-first-name').value,
        last_name: row.querySelector('.family-last-name').value,
        age_or_dob: row.querySelector('.family-age').value,
        gender: row.querySelector('.family-gender-select').value,
        profession: row.querySelector('.family-profession-value').value,
        contact_number: row.querySelector('.family-contact').value
      });
    });
    return out;
  }

  function collectState(){
    var programmeChip = document.querySelector('#programmeChips .chip.selected');
    var modeChip = document.querySelector('#paymentModeChips .chip.selected');
    var jilaHidden = document.querySelector('input[name="jila_id"]');
    var prakhandHidden = document.querySelector('input[name="prakhand_id"]');
    var lockedPrantId = document.getElementById('lockedPrantId');

    return {
      draft_id: draftIdInput.value,
      prant_id: prant ? prant.value : (lockedPrantId ? lockedPrantId.value : ''),
      jila_id: jila ? jila.value : (jilaHidden ? jilaHidden.value : ''),
      prakhand_id: prakhand ? prakhand.value : (prakhandHidden ? prakhandHidden.value : ''),
      programme_code: programmeChip ? programmeChip.dataset.code : '',
      payment_mode: modeChip ? modeChip.dataset.mode : 'online',
      member_first_name: memberFirstName.value,
      member_last_name: memberLastName.value,
      age_or_dob: ageOrDob.value,
      gender: genderSelect.value,
      profession: professionValue.value,
      member_phone: memberPhone.value,
      email: emailInput.value,
      address: addressInput.value,
      pincode: pincodeInput.value,
      member_pan: memberPan.value,
      amount: amountInput.value,
      cheque_number: chequeNumber.value,
      cheque_bank_name: chequeBankName.value,
      cheque_branch: chequeBranch.value,
      cheque_date: chequeDate.value,
      family: collectFamilyState()
    };
  }

  function saveLocal(state){
    try { localStorage.setItem('vhp_draft_' + state.draft_id, JSON.stringify(state)); } catch (err) { /* storage full/unavailable */ }
  }

  function scheduleAutosave(){
    ensureDraftId();
    saveLocal(collectState());
    if (autosaveNote) {
      var now = new Date();
      autosaveNote.textContent = 'Saved on this device ' + now.getHours() + ':' + String(now.getMinutes()).padStart(2, '0');
    }
  }

  form.addEventListener('input', scheduleAutosave);
  form.addEventListener('change', scheduleAutosave);

  form.addEventListener('submit', function(e){
    if (!isFormValid()) {
      e.preventDefault();
      return;
    }
    if (draftIdInput.value) {
      try { localStorage.removeItem('vhp_draft_' + draftIdInput.value); } catch (err) { /* best effort */ }
    }
  });

  // ---- Resume: an explicit ?resume=<id> from the Enrolments list, or a
  // bounce-back from a failed server validation (same browser still has
  // the localStorage copy under the draft_id the server handed back). ----
  function applyState(state){
    if (!state) { return; }
    draftIdInput.value = state.draft_id || RESUME_DRAFT_ID || '';

    var proceed = Promise.resolve();
    if (prant && state.prant_id) {
      prant.value = state.prant_id;
      proceed = loadJilas(state.prant_id).then(function(){
        if (state.jila_id) {
          jila.value = state.jila_id;
          return loadPrakhands(state.jila_id).then(function(){
            if (state.prakhand_id) { prakhand.value = state.prakhand_id; }
          });
        }
      });
    }

    proceed.then(function(){
      if (state.programme_code) {
        var chip = document.querySelector('#programmeChips .chip[data-code="' + state.programme_code + '"]');
        if (chip) { chip.click(); }
      }
      if (state.payment_mode) { selectPaymentMode(state.payment_mode); }

      memberFirstName.value = state.member_first_name || '';
      memberLastName.value = state.member_last_name || '';
      ageOrDob.value = state.age_or_dob || '';
      genderSelect.value = state.gender || '';
      memberPhone.value = state.member_phone || '';
      emailInput.value = state.email || '';
      addressInput.value = state.address || '';
      pincodeInput.value = state.pincode || '';
      if (memberPan) { memberPan.value = state.member_pan || ''; }
      chequeNumber.value = state.cheque_number || '';
      chequeBankName.value = state.cheque_bank_name || '';
      chequeBranch.value = state.cheque_branch || '';
      chequeDate.value = state.cheque_date || '';
      setProfessionValue(professionSelect, professionOther, professionValue, state.profession || '');

      if (state.family && state.family.length) {
        state.family.forEach(function(fm){ createFamilyRow(fm); });
      }

      if (!isHcSelected() && state.amount) { amountInput.value = state.amount; }

      updatePanRequirement();
      checkPhoneDuplicate();
    });
  }

   // ---- Default location: Prant/Jila/Prakhand Admins can be assigned
  // several locations (unlike a Karyakarta, who is locked to one), but
  // when the server resolved their assignment down to exactly one
  // Prant/Jila/Prakhand it's handed down via data-default-* attributes —
  // pre-select it the same way a resumed draft would, without locking the
  // picker, so it's still free to change. Skipped entirely when resuming
  // a draft, since the draft's own saved location wins instead. ----
  function applyLocationDefaults(){
    if (!prant) { return; }
    var defaultPrantId = prant.getAttribute('data-default-prant');
    if (!defaultPrantId) { return; }
    prant.value = defaultPrantId;
    loadJilas(defaultPrantId).then(function(){
      var defaultJilaId = jila ? jila.getAttribute('data-default-jila') : '';
      if (!defaultJilaId) { return; }
      jila.value = defaultJilaId;
      return loadPrakhands(defaultJilaId).then(function(){
        var defaultPrakhandId = prakhand ? prakhand.getAttribute('data-default-prakhand') : '';
        if (defaultPrakhandId) { prakhand.value = defaultPrakhandId; }
      });
    });
  }

  var effectiveResumeId = RESUME_DRAFT_ID || (RESUME_DRAFT && RESUME_DRAFT.draft_id) || null;
  var localResume = null;
  if (effectiveResumeId) {
    try { localResume = JSON.parse(localStorage.getItem('vhp_draft_' + effectiveResumeId) || 'null'); } catch (err) { /* ignore */ }
  }
  if (localResume) {
    applyState(localResume);
  } else if (RESUME_DRAFT) {
    applyState(RESUME_DRAFT);
  } else {
    applyLocationDefaults();
  }
})();
</script>

<?= $this->endSection() ?>
