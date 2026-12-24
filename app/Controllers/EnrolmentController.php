<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Entities\Enrolment;
use App\Entities\User;
use App\Libraries\Enrolment\AgeParser;
use App\Libraries\Enrolment\EnrolmentService;
use App\Models\AuditLogModel;
use App\Models\CashRemittanceModel;
use App\Models\EnrolmentDraftModel;
use App\Models\EnrolmentFamilyMemberModel;
use App\Models\EnrolmentModel;
use App\Models\JilaModel;
use App\Models\PrakhandModel;
use App\Models\PrantModel;
use App\Models\ProgrammeModel;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class EnrolmentController extends BaseController
{
    /**
     * Preset options for the Member/family "Profession" field — picking
     * "Others" reveals a free-text field on the form instead of adding a
     * 16th named option here.
     */
    // public const PROFESSIONS = [
    //     'Agriculture', 'Armed Forces', 'Business', 'CA/CS', 'Doctor', 'Educator',
    //     'Engineer', 'Govt/PSU/Public Service', 'Home Maker', 'Pracharak', 'Private Service',
    //     'Retired', 'Sangh Parivar', 'Social Service/NGO', 'Self Employed', 'Student', 'Others',
    // ];

   public const PROFESSIONS = [
    'Advocate/अधिवक्ता',
    'Agriculture/किसान',
    'Business/व्यापार',
    'CA/CS',
    'Educator/शिक्षा संस्थान',
    'Engineer/इंजिनियर',
    'Entrepreneur, Industry/उद्योजक',
    'Full timer,Pracharak/पूर्णकालिक, वानप्रस्थी, प्रचारक',
    'Govt services/सरकारी सर्विस',
    'Home Maker/गृहिणी',
    'Medical/वैद्यकीय',
    'Private service/निजी सर्विस',
    'Professor/प्राध्यापक',
    'Property Dealer/प्रॉपर्टी डीलर',
    'Retired/सेवानिवृत्त',
    'Social service/समाजिक कार्य',
    'Student/विद्यार्थी',
    'Teacher/अध्यापक',
    'Others/अन्य'
];


    private function service(): EnrolmentService
    {
        return new EnrolmentService();
    }

    private function authorize(int $id): Enrolment
    {
        // includeOwnCollections=true: a row the Drafts/Awaiting Payment
        // tabs show because its own creator collected it outside their
        // assigned location must still open when that creator clicks
        // Continue/View on it, not 404 — see EnrolmentModel::scopedTo().
        $enrolment = (new EnrolmentModel())->scopedTo($this->currentUser())->find($id);
        if (! $enrolment) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $enrolment;
    }

    /**
     * Manual payment reconciliation bypasses the gateway's own payment
     * verification entirely — it exists only for the rare case of a
     * genuine payment whose webhook never arrived, not as a general
     * "mark this paid" shortcut. Restricted to Dev Admin (a technical/
     * support account, not part of the field admin hierarchy) rather than
     * gated through the normal module-permission system, same spirit as
     * the Dev Admin exemptions elsewhere in this controller.
     */
    private function requireDevAdmin(): void
    {
        if (! $this->currentUser()->isDevAdmin()) {
            throw PageNotFoundException::forPageNotFound();
        }
    }

    /**
     * A filter GET param applied identically wherever the same filtered set
     * of enrolments is needed — the list itself, the quick-stat totals
     * above it, and the CSV export — so all three always agree with each
     * other instead of the export silently ignoring an active filter.
     *
     * Baseline-restricted to receipted (paid) enrolments — a still-pending
     * one (otp_pending/awaiting_payment) has no confirmed amount yet and
     * lives in its own "Awaiting Payment" tab instead, so it never
     * inflates this register's headcount or Total Amount.
     */
    private function applyFilters($model)
    {
        $get = $this->request->getGet();

        // Baseline restricts to receipted statuses only when no specific
        // status was asked for. cash_collected is deliberately excluded
        // from RECEIPTED_STATUSES (see Enrolment::RECEIPTED_STATUSES'
        // own comment — no receipt exists yet for it), so ANDing that
        // baseline on top of an explicit ?status=cash_collected would
        // always produce zero rows: "status IN (paid, cash_pending_remit,
        // remitted) AND status = cash_collected" can never both be true.
        // Picking an explicit status replaces the baseline instead.
        if (! empty($get['status'])) {
            $model->where('enrolments.status', $get['status']);
        } else {
            $model->whereIn('enrolments.status', Enrolment::RECEIPTED_STATUSES);
        }

        if (! empty($get['programme'])) {
            $model->where('programmes.code', $get['programme']);
        }
        if (! empty($get['mode'])) {
            $model->where('enrolments.payment_mode', $get['mode']);
        }
        if (! empty($get['from'])) {
            $model->where('enrolments.created_at >=', $get['from'] . ' 00:00:00');
        }
        if (! empty($get['to'])) {
            $model->where('enrolments.created_at <=', $get['to'] . ' 23:59:59');
        }
        if (! empty($get['q'])) {
            $search = trim($get['q']);
            $model->groupStart()
                ->like('members.name', $search)
                ->orLike('members.phone', $search)
                ->orLike('enrolments.receipt_no', $search)
                ->orLike('users.name', $search)
                ->groupEnd();
        }

        return $model;
    }

    public function index()
    {
        $actor = $this->currentUser();

        // CAMPAIGN LITE MODE — temporarily disabled for the high-traffic
        // enrolment window: every extra COUNT/SUM/JOIN query below ran on
        // every single load of this page purely for tab badges and KPI
        // cards, competing with the New Enrolment form (the one thing that
        // must stay fast) for DB capacity. None of this touches the actual
        // submit path (store()/prepareEnrolmentData()/EnrolmentService::
        // start()) — this only removes read-side stats from this list
        // page. Restore pruneExpired() + the two real counts below once
        // the campaign's traffic has eased.
        // (new EnrolmentDraftModel())->pruneExpired();
        $draftCount    = 0;
        $awaitingCount = 0;

        if ($this->request->getGet('view') === 'drafts') {
            $search      = trim((string) $this->request->getGet('q'));
            $draftsModel = (new EnrolmentDraftModel())->scopedTo($actor);
            if ($search !== '') {
                $draftsModel->groupStart()
                    ->like('member_name', $search)
                    ->orLike('member_phone', $search)
                    ->groupEnd();
            }

            $drafts = $draftsModel->orderBy('updated_at', 'DESC')->paginate(25);

            return view('enrolments/index', [
                'title'         => 'Enrolments',
                'view'          => 'drafts',
                'drafts'        => $drafts,
                'draftsPager'   => $draftsModel->pager,
                'search'        => $search,
                'draftCount'    => $draftCount,
                'awaitingCount' => $awaitingCount,
                'programmes'    => (new ProgrammeModel())->active(),
            ]);
        }

        // Paginated rather than findAll() — this tab accumulates
        // indefinitely over the life of the campaign (started-but-
        // abandoned enrolments), and loading the whole unbounded set at
        // once is exactly what was exhausting PHP's memory limit here
        // (see the 2026-12-03 incident on this and the Reports page).
        if ($this->request->getGet('view') === 'awaiting') {
            $search        = trim((string) $this->request->getGet('q'));
            $awaitingModel = (new EnrolmentModel())->scopedTo($actor)->withDetails()
                ->whereIn('enrolments.status', Enrolment::AWAITING_STATUSES);
            if ($search !== '') {
                $awaitingModel->groupStart()
                    ->like('members.name', $search)
                    ->orLike('members.phone', $search)
                    ->groupEnd();
            }

            $awaiting = $awaitingModel->orderBy('enrolments.created_at', 'DESC')->paginate(25);

            return view('enrolments/index', [
                'title'         => 'Enrolments',
                'view'          => 'awaiting',
                'awaiting'      => $awaiting,
                'awaitingPager' => $awaitingModel->pager,
                'search'        => $search,
                'draftCount'    => $draftCount,
                'awaitingCount' => $awaitingCount,
                // Bulk-removing stale awaiting-payment rows is a Jila
                // Admin-and-up action — see removeAwaiting() — so the
                // view only shows the select/remove controls at all when
                // this is true.
                'canRemoveAwaiting' => User::rank($actor->role) >= User::rank(User::ROLE_SUB_ADMIN),
            ]);
        }

        $model = $this->applyFilters((new EnrolmentModel())->scopedTo($actor)->withDetails());
        $enrolments = $model->orderBy('enrolments.created_at', 'DESC')->paginate(25);

        // CAMPAIGN LITE MODE — the three blocks below (amount-totals KPIs,
        // the person headcount, and the cash-remittance-due table) are
        // each an extra query on top of the one the page actually needs
        // (the paginated list above). Gated behind an explicit "Show
        // counts" click (?showcounts=1) during the high-traffic enrolment
        // window instead of running on every page load — nothing auto-
        // runs these, only an explicit click.
        $totalPersons = $model->pager->getTotal();
        $sums       = null;
        $dueRows    = [];
        $showCounts = (bool) $this->request->getGet('showcounts');

        if ($showCounts) {
            $sums = $this->applyFilters((new EnrolmentModel())->scopedTo($actor)->joinDetails())
                ->select('
                    SUM(enrolments.amount) AS total_amount,
                    SUM(CASE WHEN enrolments.payment_mode IN ("upi","qr","autopay") THEN enrolments.amount ELSE 0 END) AS upi_amount,
                    SUM(CASE WHEN enrolments.payment_mode = "cash" THEN enrolments.amount ELSE 0 END) AS cash_amount
                ', false)
                ->first();

            $headcount = $this->applyFilters((new EnrolmentModel())->scopedTo($actor)->joinDetails())
                ->join('enrolment_family_members efm', 'efm.enrolment_id = enrolments.id', 'left')
                ->select('COUNT(DISTINCT enrolments.id) AS enrolment_count, COUNT(efm.id) AS family_count', false)
                ->first();
            $totalPersons = (int) ($headcount->enrolment_count ?? 0) + (int) ($headcount->family_count ?? 0);

            $visibleUserIds = array_column((new UserModel())->visibleTo($actor)->select('id')->findAll(), 'id');
            $dueRows = $visibleUserIds === [] ? [] : db_connect()->table('cash_remittances cr')
                ->select('cr.*, u.name AS user_name')
                ->join('users u', 'u.id = cr.user_id')
                ->whereIn('cr.user_id', $visibleUserIds)
                ->where('cr.status', 'due')
                ->orderBy('cr.created_at', 'ASC')
                ->get()->getResultArray();
        }

        // One grouped query for every row on this page, rather than one
        // query per row — the family list is shown nested under each
        // enrolment's own head-of-family name in the table.
        $familyByEnrolment = (new EnrolmentFamilyMemberModel())
            ->forEnrolments(array_map(static fn ($e) => $e->id, $enrolments));

        return view('enrolments/index', [
            'title'             => 'Enrolments',
            'view'              => 'list',
            'draftCount'        => $draftCount,
            'awaitingCount'     => $awaitingCount,
            'enrolments'        => $enrolments,
            'familyByEnrolment' => $familyByEnrolment,
            'pager'             => $model->pager,
            'programmes'        => (new ProgrammeModel())->active(),
            'totalCount'        => $model->pager->getTotal(),
            'totalPersons'      => $totalPersons,
            'showCounts'        => $showCounts,
            'totalAmount'       => (float) ($sums?->total_amount ?? 0),
            'upiAmount'         => (float) ($sums?->upi_amount ?? 0),
            'cashAmount'        => (float) ($sums?->cash_amount ?? 0),
            'dueRows'           => $dueRows,
            // A cheque's "Reconcile"/"Bounced" row actions are a Prant
            // Admin-and-up action — see reconcileCheque()/bounceCheque().
            // Visibility only; authorize()'s own scopedTo() lookup inside
            // those actions is still what actually enforces a Pranta/
            // Kendreeya Admin can only reach their own Prant's rows.
            'canReconcileCheque' => User::rank($actor->role) >= User::rank(User::ROLE_PRANTA_ADMIN),
        ]);
    }

    /** Marks a non-Hithachintak cash remittance received — Hithachintak's own cash never reaches this state (see EnrolmentService::confirmCashRemittance()). */
    public function remitCash()
    {
        $id     = (int) $this->request->getPost('remittance_id');
        $upiRef = (string) $this->request->getPost('upi_ref');

        $model = new CashRemittanceModel();
        $row   = $model->find($id);
        if (! $row || $row['status'] !== 'due') {
            return redirect()->to('/admin/enrolments')->with('error', 'Already reconciled or not found.');
        }

        if ($row['enrolment_id']) {
            $enrolment = (new EnrolmentModel())->find($row['enrolment_id']);
            if ($enrolment && ! $enrolment->hasReceipt()) {
                // A due row still without a receipt is a Hithachintak cash
                // enrolment awaiting its instant gateway remittance — that
                // step, and the receipt it produces, can only be completed
                // through the enrolment's own Cashfree payment, never a
                // manual note here (that would bypass the gateway entirely).
                return redirect()->to('/admin/enrolments')
                    ->with('error', 'This Hithachintak cash is still awaiting the Karyakarta\'s UPI payment on the gateway — open the enrolment to complete it.');
            }
        }

        $model->update($id, [
            'status'      => 'remitted',
            'upi_ref'     => $upiRef ?: null,
            'remitted_at' => date('Y-m-d H:i:s'),
        ]);

        if ($row['enrolment_id']) {
            (new EnrolmentModel())->update($row['enrolment_id'], ['status' => 'remitted']);
        }

        (new AuditLogModel())->record($this->currentUser()->id, 'cash_remitted', 'cash_remittance', $id, ['amount' => $row['amount']]);

        return redirect()->to('/admin/enrolments')->with('success', 'Marked as remitted.');
    }

    /**
     * Bulk-clears stale "Awaiting Payment" rows (otp_pending/
     * awaiting_payment) selected from that tab — started but abandoned,
     * never actually paid for. Marked cancelled rather than deleted, so
     * the row's history stays put but the member's phone number is freed
     * for a fresh attempt, exactly like any other cancelled/failed
     * enrolment already is (see EnrolmentModel::hasActiveHithachintak()).
     * Jila Admin and above only — a Prakhand Admin or Karyakarta can't
     * bulk-clear these, including their own.
     */
    public function removeAwaiting()
    {
        $actor = $this->currentUser();

        if (User::rank($actor->role) < User::rank(User::ROLE_SUB_ADMIN)) {
            return redirect()->to('/admin/enrolments?view=awaiting')
                ->with('error', "You don't have permission to remove awaiting-payment enrolments.");
        }

        $ids = array_values(array_unique(array_map('intval', (array) $this->request->getPost('enrolment_ids'))));
        if (! $ids) {
            return redirect()->to('/admin/enrolments?view=awaiting')
                ->with('error', 'Select at least one enrolment to remove.');
        }

        // scopedTo() keeps this to whatever the actor can already see —
        // posting an id outside their own hierarchy can't remove it — and
        // the status filter keeps it from touching a row that isn't
        // actually awaiting payment any more (e.g. paid in another tab
        // just now).
        $matched = (new EnrolmentModel())->scopedTo($actor)
            ->whereIn('id', $ids)
            ->whereIn('status', Enrolment::AWAITING_STATUSES)
            ->findAll();

        if (! $matched) {
            return redirect()->to('/admin/enrolments?view=awaiting')
                ->with('error', 'Nothing to remove — those rows are no longer awaiting payment.');
        }

        $model = new EnrolmentModel();
        foreach ($matched as $enrolment) {
            $model->update($enrolment->id, ['status' => Enrolment::STATUS_CANCELLED]);
            (new AuditLogModel())->record($actor->id, 'awaiting_removed', 'enrolment', $enrolment->id, []);
        }

        $count = count($matched);

        return redirect()->to('/admin/enrolments?view=awaiting')
            ->with('success', $count . ' awaiting-payment enrolment' . ($count === 1 ? '' : 's') . ' removed.');
    }

    public function newForm()
    {
        $actor = $this->currentUser();

        // The topbar language selector picks what the member sees, not the
        // admin chrome — the form's own section labels and its receipt
        // come out in this language; the rest of the admin UI stays English.
        $lang = (string) (session('ui_language') ?? 'en');

        // A Karyakarta only ever enrols within their own fixed Prakhand —
        // asking them to re-pick Prant/Jila/Prakhand (three taps plus two
        // network round-trips for the cascading dropdowns) on every single
        // Hithachintak enrolment is pure friction in the field. Lock the
        // location to their profile instead; Admin-level users, who can
        // enrol on behalf of any location, keep the free-choice pickers.
        $lockedLocation = null;
        if ($actor->role === User::ROLE_KARYAKARTA && $actor->prant_id) {
            $prant    = (new PrantModel())->find($actor->prant_id);
            $jila     = $actor->jila_id ? (new JilaModel())->find($actor->jila_id) : null;
            $prakhand = $actor->prakhand_id ? (new PrakhandModel())->find($actor->prakhand_id) : null;
            if ($prant) {
                $lockedLocation = ['prant' => $prant, 'jila' => $jila, 'prakhand' => $prakhand];
            }
        }

         // Prant/Jila/Prakhand Admins aren't locked to one location the way
        // a Karyakarta is — they can be assigned several — but when an
        // admin's assignment happens to resolve to exactly one Prant/Jila/
        // Prakhand, pre-selecting it saves the same cascading-dropdown
        // friction without taking away their ability to pick a different
        // one. LocationScope already collapses "not this tier" and
        // "single assignment" down to a single-element array, so one rule
        // covers every tier without special-casing each role.
        $locationDefault = ['prant_id' => null, 'jila_id' => null, 'prakhand_id' => null];
        if (! $lockedLocation && ! $actor->hasGlobalAccess()) {
            $prantIds    = \App\Libraries\Rbac\LocationScope::prantIds($actor);
            $jilaIds     = \App\Libraries\Rbac\LocationScope::jilaIds($actor);
            $prakhandIds = \App\Libraries\Rbac\LocationScope::prakhandIds($actor);
            if (is_array($prantIds) && count($prantIds) === 1) {
                $locationDefault['prant_id'] = $prantIds[0];
            }
            if (is_array($jilaIds) && count($jilaIds) === 1) {
                $locationDefault['jila_id'] = $jilaIds[0];
            }
            if (is_array($prakhandIds) && count($prakhandIds) === 1) {
                $locationDefault['prakhand_id'] = $prakhandIds[0];
            }
        }

        // ?resume=<draftId> comes from the Enrolments list' "Pending
        // Drafts" tab — an autosaved-but-never-submitted form the same or
        // a different device left off on. A bounce-back from a failed
        // server-side validation carries the same draft_id via old() (the
        // form's own hidden field), so it resumes the same way — the
        // browser still has that draft in localStorage, since autosave
        // wrote it there before the failed submit ever reached the
        // server. Looked up scoped to the actor the same way authorize()
        // scopes a real enrolment, so a Karyakarta can only ever resume
        // their own drafts. The payload is handed to the view as JSON and
        // applied client-side (it has to rebuild dynamic family-member
        // rows, cascade the location selects, etc.) — this isn't
        // prefilling individual field values server-side.
        $resumeId = (string) ($this->request->getGet('resume') ?? '');
        if ($resumeId === '') {
            $resumeId = (string) (old('draft_id') ?? '');
        }
        $resumeDraft = null;
        if ($resumeId !== '') {
            $draft = (new EnrolmentDraftModel())->scopedTo($actor)->find($resumeId);
            if ($draft) {
                $resumeDraft = json_decode($draft['payload'], true);
            }
        }

        // Every Admin/Karyakarta account must complete their own
        // Hithachintak self-enrolment before enrolling anyone else — the
        // form is forced into Hithachintak-only, with First name and
        // Mobile number taken from the account itself (and locked, so
        // they can't quietly enrol someone else under this gate instead).
        // Dev Admin is exempt — it's a technical/system account, not part
        // of the operational admin hierarchy this gate is aimed at.
        $selfDone   = $actor->isDevAdmin() || (new EnrolmentModel())->hasCompletedHithachintak($actor->phone);
        $forceSelf  = ! $selfDone;
        $programmes = (new ProgrammeModel())->active();
        $selfFirstName = '';
        $selfLastName  = '';
        $selfFullName = '';
        if ($forceSelf) {
            $programmes = array_values(array_filter($programmes, static fn ($p) => $p['code'] === 'hc'));
            $nameParts     = explode(' ', trim($actor->name), 2);
            $selfFirstName = $nameParts[0] ?? '';
            $selfLastName  = $nameParts[1] ?? '';
            $selfFirstName = $selfFirstName. ' ' . $selfLastName;
            $selfFullName = trim($actor->name);

        }

        return view('enrolments/new', [
            'title'             => 'New Enrolment',
            'programmes'        => $programmes,
            'prants'            => (new PrantModel())->orderBy('name', 'ASC')->findAll(),
            'professions'       => self::PROFESSIONS,
            'lang'              => $lang,
            't'                 => \App\Libraries\Enrolment\I18n::t($lang),
            'lockedLocation'    => $lockedLocation,
            'locationDefault'   => $locationDefault,
            'resumeDraftId'     => $resumeId !== '' ? $resumeId : null,
            'resumeDraft'       => $resumeDraft,
            'forceSelf'         => $forceSelf,
            'selfFirstName'     => $selfFirstName,
            'selfLastName'      => $selfLastName,
            'selfFullName'      => $selfFullName,
            'selfPhone'         => $actor->phone,
            // Lets a quick-launch link (the PWA's home-screen shortcut,
            // the Karyakarta home screen's own button) jump straight past
            // the programme picker instead of relying on it merely being
            // first in the list.
            'preselectProgramme' => $forceSelf ? 'hc' : (string) ($this->request->getGet('programme') ?? ''),
        ]);
    }

    /**
     * Autosaves an in-progress New Enrolment form as the Karyakarta types
     * — the client generates `draft_id` (a UUID) itself and keeps saving
     * under the same id, so this is always an upsert. Best-effort: the
     * client already wrote the same payload to localStorage first, so a
     * failure here (offline, a dropped request) just means the draft
     * isn't visible in the Enrolments list yet, not that it's lost.
     */
    public function saveDraft()
    {
        $id = trim((string) $this->request->getPost('draft_id'));
        if ($id === '' || ! preg_match('/^[A-Za-z0-9-]{8,36}$/', $id)) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'Invalid draft id.']);
        }

        $payloadJson = (string) $this->request->getPost('payload');
        $payload     = json_decode($payloadJson, true);
        if (! is_array($payload)) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'Invalid payload.']);
        }

        $actor = $this->currentUser();
        $model = new EnrolmentDraftModel();
        $existing = $model->find($id);
        if ($existing && (int) $existing['created_by_user_id'] !== $actor->id && ! $actor->hasGlobalAccess()) {
            throw PageNotFoundException::forPageNotFound();
        }

        $this->persistDraft($payload, $actor, $id);

        // regenerate=true rotates the CSRF token on every verified POST —
        // hand the new one back so the next autosave call (this is a
        // repeating fetch(), not a page load) doesn't fail CSRF with the
        // now-stale token it was holding.
        return $this->response->setJSON([
            'ok'        => true,
            'id'        => $id,
            csrf_token() => csrf_hash(),
        ]);
    }

    /** Fetches a draft's payload — used when resuming on a device/browser whose localStorage doesn't have it. */
    public function getDraft($id)
    {
        $draft = (new EnrolmentDraftModel())->scopedTo($this->currentUser())->find((string) $id);
        if (! $draft) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response->setJSON(['payload' => json_decode($draft['payload'], true)]);
    }

    /** Discards a pending draft from the Enrolments list — the enrolment was never started, or the Karyakarta no longer wants to resume it. */
    public function deleteDraft($id)
    {
        $model = new EnrolmentDraftModel();
        $draft = $model->scopedTo($this->currentUser())->find((string) $id);
        if ($draft) {
            $model->delete($draft['id']);
        }

        return redirect()->to('/admin/enrolments?view=drafts')->with('success', 'Draft discarded.');
    }

    public function store()
    {
        $actor = $this->currentUser();
        $post  = $this->request->getPost();

         [$data, $errors] = $this->prepareEnrolmentData($post, $actor);
        if ($errors) {
            $redirect = redirect()->back()->withInput();

            return $errors['fields'] ? $redirect->with('errors', $errors['fields']) : $redirect->with('error', $errors['message']);
        }

        $programme = (new ProgrammeModel())->byCode($data['programme_code']);

        // Cash needs confirmation that money actually changed hands
        // before the enrolment becomes real — nothing is created yet.
        // The validated submission is parked as a draft (the same
        // mechanism the New Enrolment form's own autosave already uses —
        // see persistDraft()) and the Karyakarta is asked to confirm; an
        // online payment goes straight to the gateway as always, the
        // member authorizing it on their own device there being the
        // verification an in-person cash handover doesn't have.
        if (in_array($data['payment_mode'] ?? 'online', ['cash', 'cheque'], true) && ! $programme['is_recurring']) {
            $draftId     = $this->persistDraft($post, $actor);
            $confirmPath = $data['payment_mode'] === 'cheque' ? 'confirm-cheque' : 'confirm-cash';

            return redirect()->to("/admin/enrolments/draft/{$draftId}/{$confirmPath}");
        }

        try {
            $enrolment = $this->service()->start($data, $actor);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        $this->deleteDraftFor($post, $actor);

        return redirect()->to("/admin/enrolments/{$enrolment->id}/payment?auto=1");
    }

      /**
     * Validates $post and builds the array EnrolmentService::start() wants
     * — the self-enrolment lock, field rules, minimum age (primary member
     * and every family row), and the duplicate-Hithachintak-phone check,
     * all exactly as store() used to run them inline. Works on a plain
     * array rather than the live request (validateData(), not validate()),
     * so it's shared by store()'s immediate online path and
     * confirmCashDraft()'s "yes" path, which re-validates a saved draft
     * payload the same way right before finally creating the enrolment —
     * e.g. a phone that became a duplicate in the time since the draft
     * was saved is still caught, not silently let through.
     *
     * @return array{0: ?array, 1: ?array{fields: ?array, message: ?string}}
     */
    private function prepareEnrolmentData(array $post, User $actor): array
    {

        // Same gate as newForm(): until this account's own Hithachintak
        // enrolment has a receipt, every submission from here is forced
        // to register *them* — programme, First name, and Mobile number
        // are taken from the account itself, not trusted from the
        // request, so the lock can't be bypassed by editing hidden/
        // readonly fields client-side.
        $isSelfEnrolment = ! $actor->isDevAdmin() && ! (new EnrolmentModel())->hasCompletedHithachintak($actor->phone);
        if ($isSelfEnrolment) {
            $post['programme_code'] = 'hc';
           // member_first_name carries the whole name (the form shows a
            // single "Full name" field; member_last_name is hidden and
            // always blank) — never split the account's name here.
            $post['member_first_name'] = trim($actor->name);
            $post['member_last_name']  = '';
            $post['member_phone']      = $actor->phone;
        }

        if (! empty($post['member_pan'])) {
            // Normalize before validation, not after, so a lower/mixed-case
            // PAN (people rarely type it in the printed all-caps form)
            // doesn't fail the format check that's about to run on it.
            $post['member_pan'] = strtoupper(trim($post['member_pan']));
        }

        $rules = [
            'programme_code'    => 'required',
            'prant_id'          => 'required|is_natural_no_zero',
            'member_first_name' => 'required|min_length[2]|max_length[100]',
            'member_last_name'  => 'permit_empty|max_length[100]',
            'member_phone'      => 'required|regex_match[/^[6-9][0-9]{9}$/]',
            'age_or_dob'        => 'required|max_length[30]',
            'address'           => 'required|max_length[255]',
           // 'pincode'           => 'required|regex_match[/^[0-9]{6}$/]',
            'email'             => 'permit_empty|valid_email',
            'amount'            => 'permit_empty|numeric',
            'gender'            => 'required',
        ];

        // PAN requirement is configurable per programme (Masters →
        // Programmes → Edit, pan_threshold) — null means never required
        // by amount; a numeric value means required once the (effective,
        // floor-applied) amount exceeds it, e.g. 0 for "always" (every
        // real amount is > 0) or 2,000 for the usual donation-compliance
        // threshold. "min" mode floors a low/blank submitted amount up to
        // the programme's own rate before this comparison, mirroring
        // exactly what EnrolmentService::start() itself does when
        // resolving the real amount — never just the raw submitted
        // figure, or a floor above the threshold could go unenforced.
        $programme = (new ProgrammeModel())->byCode((string) ($post['programme_code'] ?? ''));
        if ($programme && $programme['pan_threshold'] !== null) {
            // Collected (shown on the form) below the threshold too, just
            // not required — a donor who wants to give it voluntarily on a
            // smaller amount still has a valid-format PAN stored, not
            // whatever they happened to type.
            $rules['member_pan'] = 'permit_empty|regex_match[/^[A-Z]{5}[0-9]{4}[A-Z]$/]';

            $effectiveAmount = (float) ($post['amount'] ?? 0);
            if (($programme['mode'] ?? null) === 'min') {
                $effectiveAmount = max($effectiveAmount, (float) $programme['rate']);
            }
            if ($effectiveAmount > (float) $programme['pan_threshold']) {
                $rules['member_pan'] = 'required|regex_match[/^[A-Z]{5}[0-9]{4}[A-Z]$/]';
            }
        }

        // Age/DOB and Gender are both configurable per programme too
        // (Masters → Programmes → Edit, requires_age/requires_gender) —
        // missing/null defaults to required, same as every programme's
        // behaviour before these columns existed. Never trust the client
        // to have actually hidden the field (that's purely a UX nicety in
        // the form's own JS, not a security boundary).
        if ($programme && ! ($programme['requires_age'] ?? true)) {
            $rules['age_or_dob'] = 'permit_empty|max_length[30]';
        }
        if ($programme && ! ($programme['requires_gender'] ?? true)) {
            $rules['gender'] = 'permit_empty';
        }

        // Cheque is a per-programme option too (Masters → Programmes →
        // Edit, supports_cheque) — never trust the client to have hidden
        // the option on an unsupported programme, same defense-in-depth
        // as every other programme-configurable rule above. An unknown
        // programme (null) can't support anything.
        if (($post['payment_mode'] ?? '') === 'cheque') {
            if (! $programme || empty($programme['supports_cheque'])) {
                return [null, ['fields' => null, 'message' => 'This programme does not accept cheque payments.']];
            }
            $rules['cheque_number']    = 'required|max_length[30]';
            $rules['cheque_bank_name'] = 'required|max_length[100]';
            $rules['cheque_branch']    = 'required|max_length[100]';
            $rules['cheque_date']      = 'required|valid_date';
        }

        if (! $this->validateData($post, $rules)) {
            return [null, ['fields' => $this->validator->getErrors(), 'message' => null]];
        }

        // First + last name are each checked individually above (100 chars
        // apiece) but MemberModel stores them combined with a 250-char
        // limit — a long name in both fields can pass those individual
        // checks and still fail once combined, so catch that here too.
        $memberFullName = trim($post['member_first_name'] . ' ' . ($post['member_last_name'] ?? ''));
        if (mb_strlen($memberFullName) > 250) {
            return [null, ['fields' => ['member_last_name' => 'Full name must be 250 characters or fewer.'], 'message' => null]];
        }

        // Minimum age is configurable per programme (Masters →
        // Programmes → Edit, min_age) — null/0 means no floor at all
        // (age_or_dob is still a required field, just not held to a
        // minimum value). "Age / DOB" accepts either form, so this
        // parses whichever was typed rather than assuming a format.
        $programmeMinAge = $programme ? (int) ($programme['min_age'] ?? 0) : 0;
        if ($programmeMinAge > 0) {
            $age = AgeParser::yearsFromInput($post['age_or_dob']);
            if ($age === null || $age < $programmeMinAge) {
                return [null, ['fields' => ['age_or_dob' => 'Must be at least ' . $programmeMinAge . ' years old — enter a valid age or date of birth.'], 'message' => null]];
            }
        }

        // A Hithachintak-registered number can't be reused as the primary
        // member of a second Hithachintak enrolment (client already warns
        // about this on blur — this is the authoritative check, never
        // trust the browser to have actually run it). Other programmes
        // don't share this restriction, and this account's own forced
        // self-enrolment is exempt too — retrying/resuming a self-
        // enrolment that previously stalled (e.g. at OTP) is expected,
        // not a duplicate.
       $phoneDigits = preg_replace('/\\D/', '', (string) $post['member_phone']);
        if ($programme && $programme['code'] === 'hc') {
            $enrolmentModel = new EnrolmentModel();

            if (! $isSelfEnrolment && $enrolmentModel->hasActiveHithachintak($phoneDigits)) {
                return [null, ['fields' => null, 'message' => 'This mobile number is already registered for Hithachintak.']];
            }
            $enrolmentModel->cancelStaleAwaitingHithachintak($phoneDigits, $actor->id);
        }

        // Family members are a per-programme concept now (Masters →
        // Programmes → Edit, supports_family_members) — any programme
        // that doesn't support it drops anything submitted here, never
        // trusting the client to have actually hidden the section (that's
        // purely a UX nicety in the form's own JS, not a security
        // boundary).
        $familyMembers = [];
        if ($programme && ! empty($programme['supports_family_members'])) {
            $familyFirstNames  = $post['family_first_name'] ?? [];
            $familyLastNames   = $post['family_last_name'] ?? [];
            $familyAges        = $post['family_age'] ?? [];
            $familyProfessions = $post['family_profession'] ?? [];
            $familyContacts    = $post['family_contact'] ?? [];
            $familyGenders     = $post['family_gender'] ?? [];
            foreach ($familyFirstNames as $i => $firstName) {
                 // A row with no name at all is an untouched extra row, not a
                // real family member — EnrolmentService drops it silently.
                // A row the admin actually filled in is held to the same
                // minimum age as the primary member (same programme-
                // configurable floor, see above), as a real validation
                // error rather than a silent drop that would otherwise lose
                // a family member the admin thinks they successfully added.
                if (trim((string) $firstName) !== '' && $programmeMinAge > 0) {
                    $famAge = AgeParser::yearsFromInput($familyAges[$i] ?? null);
                    if ($famAge === null || $famAge < $programmeMinAge) {
                        return [null, ['fields' => ['family_age' => 'Family member ' . ($i + 1) . ': must be at least ' . $programmeMinAge . ' years old — enter a valid age or date of birth.'], 'message' => null]];
                    }
                }

                $gender = $familyGenders[$i] ?? null;

                $familyMembers[] = [
                    'first_name'     => $firstName,
                    'last_name'      => $familyLastNames[$i] ?? null,
                    'age_or_dob'     => $familyAges[$i] ?? null,
                    'profession'     => $familyProfessions[$i] ?? null,
                    'contact_number' => $familyContacts[$i] ?? null,
                    'gender'         => in_array($gender, ['Male', 'Female', 'Other'], true) ? $gender : null,
                ];
            }
        }

        return [[
            'programme_code'    => $post['programme_code'],
            'prant_id'          => $post['prant_id'],
            'jila_id'           => ($post['jila_id'] ?? '') ?: null,
            'prakhand_id'       => ($post['prakhand_id'] ?? '') ?: null,
            // The form no longer has its own language picker (the
            // topbar selector already sets this, redundantly) — take
            // it from the same session value newForm() rendered the
            // page with, not a submitted field.
            'language'          => (string) (session('ui_language') ?? 'en'),
            'payment_mode'      => in_array($post['payment_mode'] ?? '', ['cash', 'cheque'], true) ? $post['payment_mode'] : 'online',
            'member_first_name' => $post['member_first_name'],
            'member_last_name'  => $post['member_last_name'] ?? null,
            'member_phone'      => preg_replace('/\D/', '', $post['member_phone']),
            'email'             => $post['email'] ?? null,
            'age_or_dob'        => $post['age_or_dob'] ?? null,
            'gender'            => $post['gender'],
            'profession'        => $post['profession'] ?? null,
            'address'           => $post['address'] ?? null,
            'pincode'           => $post['pincode'] ?? null,
            'pan'               => ! empty($post['member_pan']) ? $post['member_pan'] : null,
            'amount'            => $post['amount'] ?? 0,
            'family_members'    => $familyMembers,
        ], null];
    }

     /**
     * Saves $post as a resumable draft — the exact persistence saveDraft()
     * (the client's autosave endpoint) already uses, reused here so a
     * cash submission not yet confirmed as paid persists through that
     * same single mechanism the Pending Drafts page and the New Enrolment
     * form's own resume already understand, rather than inventing a
     * second kind of saved-but-incomplete enrolment.
     */
    private function persistDraft(array $post, User $actor, ?string $draftId = null): string
    {
        $id = $draftId ?? trim((string) ($post['draft_id'] ?? ''));
        if ($id === '' || ! preg_match('/^[A-Za-z0-9-]{8,36}$/', $id)) {
            $id = bin2hex(random_bytes(16)); // the client always attaches one — this only covers a missing/malformed fallback
        }

        $model    = new EnrolmentDraftModel();
        $existing = $model->find($id);

        $memberName = trim(
            (string) ($post['member_first_name'] ?? '') . ' ' . (string) ($post['member_last_name'] ?? '')
        );

        // Stored so the Pending Drafts tab can display and search by phone
        // — previously left out entirely, which is also why the column was
        // always blank on that tab despite the view already expecting it.
        $memberPhone = preg_replace('/\D/', '', (string) ($post['member_phone'] ?? ''));

        $model->save([
            'id'                 => $id,
            'created_by_user_id' => $existing['created_by_user_id'] ?? $actor->id,
            'prant_id'           => $post['prant_id'] ?? null,
            'jila_id'            => $post['jila_id'] ?? null,
            'prakhand_id'        => $post['prakhand_id'] ?? null,
            'programme_code'     => $post['programme_code'] ?? null,
            'member_name'        => $memberName !== '' ? $memberName : null,
            'member_phone'       => $memberPhone !== '' ? $memberPhone : null,
            'payload'            => json_encode($post),
        ]);

        return $id;
    }

     /** The enrolment is real now — the autosaved draft it may have started from has served its purpose. Best-effort: a missing or already-cleared draft is not an error worth surfacing here. */
    private function deleteDraftFor(array $post, User $actor): void
    {
        $draftId = trim((string) ($post['draft_id'] ?? ''));
        if ($draftId !== '') {
            (new EnrolmentDraftModel())->where('id', $draftId)->where('created_by_user_id', $actor->id)->delete();
        }
    }

        /**
     * "Was cash received?" — the confirmation a cash submission from the
     * New Enrolment form waits at before the enrolment is actually
     * created (see store()'s own comment). Nothing exists yet except the
     * draft; Yes finalizes it straight through to a receipt, No just
     * leaves the draft sitting in Pending Drafts exactly as it already
     * is.
     */
    public function showConfirmCashDraft($draftId)
    {
        $draft = (new EnrolmentDraftModel())->scopedTo($this->currentUser())->find((string) $draftId);
        if (! $draft) {
            throw PageNotFoundException::forPageNotFound();
        }

        $payload = json_decode($draft['payload'], true) ?: [];

        return view('enrolments/confirm_cash', [
            'title'      => 'Confirm Cash Received',
            'actionUrl'  => site_url('admin/enrolments/draft/' . $draftId . '/confirm-cash'),
            'backUrl'    => site_url('admin/enrolments/new') . '?resume=' . urlencode((string) $draftId),
            'isDraft'    => true,
            'memberName' => $draft['member_name'] ?: trim(
                (string) ($payload['member_first_name'] ?? '') . ' ' . (string) ($payload['member_last_name'] ?? '')
            ),
        ]);
    }

    public function confirmCashDraft($draftId)
    {
        $actor = $this->currentUser();
        $model = new EnrolmentDraftModel();
        $draft = $model->scopedTo($actor)->find((string) $draftId);
        if (! $draft) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ((string) $this->request->getPost('cash_received') !== 'yes') {
            return redirect()->to('/admin/enrolments?view=drafts')
                ->with('success', 'Saved as a draft — resume it once the cash is received.');
        }

        $payload = json_decode($draft['payload'], true) ?: [];

        [$data, $errors] = $this->prepareEnrolmentData($payload, $actor);
        if ($errors) {
            // The draft stays exactly as it was — the Karyakarta fixes
            // whatever's wrong from the New Enrolment form (resumed from
            // this same draft) and comes back through this same
            // confirmation once it's valid again.
            return redirect()->to('/admin/enrolments/new?resume=' . urlencode((string) $draftId))
                ->with('error', $errors['message'] ?? 'This enrolment needs a fix before it can be confirmed — please review it and try again.');
        }

        try {
            $enrolment = $this->service()->start($data, $actor);
        } catch (\InvalidArgumentException $e) {
            return redirect()->to('/admin/enrolments/new?resume=' . urlencode((string) $draftId))->with('error', $e->getMessage());
        }
        $enrolment = $this->service()->markCashCollected($enrolment);
        $model->delete($draftId);

        return redirect()->to($this->nextStepUrl($enrolment));
    }

    /** Same draft-confirmation flow as showConfirmCashDraft(), for a cheque — see store()'s own comment on why both pause at a draft first. */
    public function showConfirmChequeDraft($draftId)
    {
        $draft = (new EnrolmentDraftModel())->scopedTo($this->currentUser())->find((string) $draftId);
        if (! $draft) {
            throw PageNotFoundException::forPageNotFound();
        }

        $payload = json_decode($draft['payload'], true) ?: [];

        return view('enrolments/confirm_cheque', [
            'title'          => 'Confirm Cheque Received',
            'actionUrl'      => site_url('admin/enrolments/draft/' . $draftId . '/confirm-cheque'),
            'backUrl'        => site_url('admin/enrolments/new') . '?resume=' . urlencode((string) $draftId),
            'memberName'     => $draft['member_name'] ?: trim(
                (string) ($payload['member_first_name'] ?? '') . ' ' . (string) ($payload['member_last_name'] ?? '')
            ),
            'chequeNumber'   => $payload['cheque_number'] ?? '',
            'chequeBankName' => $payload['cheque_bank_name'] ?? '',
            'chequeBranch'   => $payload['cheque_branch'] ?? '',
            'chequeDate'     => $payload['cheque_date'] ?? '',
        ]);
    }

    public function confirmChequeDraft($draftId)
    {
        $actor = $this->currentUser();
        $model = new EnrolmentDraftModel();
        $draft = $model->scopedTo($actor)->find((string) $draftId);
        if (! $draft) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ((string) $this->request->getPost('cheque_received') !== 'yes') {
            return redirect()->to('/admin/enrolments?view=drafts')
                ->with('success', 'Saved as a draft — resume it once the cheque is received.');
        }

        $payload = json_decode($draft['payload'], true) ?: [];

        [$data, $errors] = $this->prepareEnrolmentData($payload, $actor);
        if ($errors) {
            return redirect()->to('/admin/enrolments/new?resume=' . urlencode((string) $draftId))
                ->with('error', $errors['message'] ?? 'This enrolment needs a fix before it can be confirmed — please review it and try again.');
        }

        try {
            $enrolment = $this->service()->start($data, $actor);
        } catch (\InvalidArgumentException $e) {
            return redirect()->to('/admin/enrolments/new?resume=' . urlencode((string) $draftId))->with('error', $e->getMessage());
        }
        $enrolment = $this->service()->markChequeCollected($enrolment, [
            'cheque_number'    => trim((string) ($payload['cheque_number'] ?? '')),
            'cheque_bank_name' => trim((string) ($payload['cheque_bank_name'] ?? '')),
            'cheque_branch'    => trim((string) ($payload['cheque_branch'] ?? '')) ?: null,
            'cheque_date'      => $payload['cheque_date'] ?? null,
        ]);
        $model->delete($draftId);

        return redirect()->to($this->nextStepUrl($enrolment));
    }

    /**
     * The acknowledgement a cheque enrolment sits behind until a Prant
     * Admin or above reconciles it (see reconcileCheque()) — explicitly
     * not a receipt (Enrolment::hasReceipt() is false, no receipt_no
     * exists yet): it only confirms the cheque was received and logged,
     * not that the money has actually cleared.
     */
    public function showChequeAcknowledgement($id)
    {
        $id = (int) $id;

        $enrolment = $this->authorize($id);
        if ($enrolment->status !== Enrolment::STATUS_CHEQUE_PENDING_CLEARANCE) {
            return redirect()->to($this->nextStepUrl($enrolment));
        }

        $member    = (new \App\Models\MemberModel())->find($enrolment->member_id);
        $programme = (new ProgrammeModel())->find($enrolment->programme_id);

        return view('enrolments/cheque_acknowledgement', [
            'title'      => 'Cheque Acknowledgement',
            'enrolment'  => $enrolment,
            'member'     => $member,
            'programme'  => $programme,
        ]);
    }

    /**
     * A cheque is only confirmed money once the bank has actually cleared
     * it — restricted to Prant Admin and above (and, below Dev/Super
     * Admin, implicitly scoped to the actor's own Prant by authorize()'s
     * own scopedTo() lookup: a Pranta/Kendreeya Admin simply can't find an
     * enrolment outside their Prant to reconcile in the first place).
     * Issues the permanent receipt through the same pipeline as every
     * other payment mode — see EnrolmentService::confirmChequeCleared().
     */
    public function reconcileCheque($id)
    {
        $id    = (int) $id;
        $actor = $this->currentUser();
        if (User::rank($actor->role) < User::rank(User::ROLE_PRANTA_ADMIN)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $enrolment = $this->authorize($id);
        if ($enrolment->status !== Enrolment::STATUS_CHEQUE_PENDING_CLEARANCE) {
            return redirect()->to('/admin/enrolments')->with('error', 'This enrolment is not awaiting cheque clearance.');
        }

        $enrolment = $this->service()->confirmChequeCleared($enrolment);

        return redirect()->to($this->nextStepUrl($enrolment))->with('success', 'Cheque reconciled — receipt issued.');
    }

    /** The cheque bounced — see EnrolmentService::markChequeBounced(). Same access as reconcileCheque(). */
    public function bounceCheque($id)
    {
        $id    = (int) $id;
        $actor = $this->currentUser();
        if (User::rank($actor->role) < User::rank(User::ROLE_PRANTA_ADMIN)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $enrolment = $this->authorize($id);
        if ($enrolment->status !== Enrolment::STATUS_CHEQUE_PENDING_CLEARANCE) {
            return redirect()->to('/admin/enrolments')->with('error', 'This enrolment is not awaiting cheque clearance.');
        }

        $this->service()->markChequeBounced($enrolment);

        return redirect()->to('/admin/enrolments')->with('success', 'Cheque marked as bounced.');
    }

    /**
     * Same confirmation as confirmCashDraft(), for the rare enrolment
     * still sitting in the old otp_pending status from before this
     * replaced the OTP step — nextStepUrl() routes any such row here
     * instead of to the no-longer-existing /otp page. A real row already
     * exists in this case (unlike the draft path), so "No" just leaves it
     * where it is rather than trying to turn a real enrolment back into a
     * draft.
     */
    public function showConfirmCash($id)
    {
        $id = (int) $id;

        $enrolment = $this->authorize($id);
        if ($enrolment->status !== Enrolment::STATUS_OTP_PENDING) {
            return redirect()->to($this->nextStepUrl($enrolment));
        }

        $member = (new \App\Models\MemberModel())->find($enrolment->member_id);

        return view('enrolments/confirm_cash', [
            'title'      => 'Confirm Cash Received',
            'actionUrl'  => site_url('admin/enrolments/' . $id . '/confirm-cash'),
            'backUrl'    => site_url('admin/enrolments'),
            'isDraft'    => false,
            'memberName' => $member['name'] ?? '',
        ]);
    }

    public function confirmCash($id)
    {
        $id = (int) $id;

        $enrolment = $this->authorize($id);
        if ($enrolment->status !== Enrolment::STATUS_OTP_PENDING) {
            return redirect()->to($this->nextStepUrl($enrolment));
        }

        if ((string) $this->request->getPost('cash_received') !== 'yes') {
            return redirect()->to('/admin/enrolments')
                ->with('info', 'Not confirmed yet — come back once the cash is received.');
        }

        $enrolment = $this->service()->markCashCollected($enrolment);

        return redirect()->to($this->nextStepUrl($enrolment));
    }

    public function showOtp($id)
    {
        $id = (int) $id;

        $enrolment = $this->authorize($id);
        if ($enrolment->status !== Enrolment::STATUS_OTP_PENDING) {
            return redirect()->to($this->nextStepUrl($enrolment));
        }

        $t = \App\Libraries\Enrolment\I18n::t($enrolment->language);

        return view('enrolments/otp', [
            'title'     => $t['verifyMemberTitle'],
            'enrolment' => $enrolment,
            't'         => $t,
        ]);
    }

    public function sendOtp($id)
    {
        $id = (int) $id;

        $enrolment = $this->authorize($id);

        try {
            $this->service()->issueOtp($enrolment);

            return redirect()->to("/admin/enrolments/{$id}/otp")->with('info', 'A new OTP has been sent.');
        } catch (\RuntimeException $e) {
            return redirect()->to("/admin/enrolments/{$id}/otp")->with('error', $e->getMessage());
        }
    }

    public function verifyOtp($id)
    {
        $id = (int) $id;

        $enrolment = $this->authorize($id);
        $code      = (string) $this->request->getPost('otp');

        if (! $this->service()->verifyOtp($enrolment, $code)) {
            return redirect()->to("/admin/enrolments/{$id}/otp")->with('error', 'Incorrect or expired OTP.');
        }

        return redirect()->to("/admin/enrolments/{$id}/payment");
    }

    public function showPayment($id)
    {
        $id = (int) $id;

        $enrolment = $this->authorize($id);
        if ($enrolment->status === Enrolment::STATUS_OTP_PENDING) {
            return redirect()->to("/admin/enrolments/{$id}/otp");
        }
        if ($enrolment->hasReceipt()) {
            return redirect()->to("/admin/enrolments/{$id}/receipt");
        }

        $t = \App\Libraries\Enrolment\I18n::t($enrolment->language);
        $availableGateways = $this->service()->availableGatewaysForPrant($enrolment->prant_id);

        return view('enrolments/payment', [
            'title'     => $t['paymentTitle'],
            'enrolment' => $enrolment,
            't'         => $t,
            'programme' => (new ProgrammeModel())->find($enrolment->programme_id),
            'gatewayReady'      => $availableGateways !== [],
            'availableGateways' => $availableGateways,
           // 'gatewayReady' => (new \App\Libraries\Cashfree\CashfreeClient())->isConfiguredForPrant($enrolment->prant_id),
            // Set only on the redirect straight from the New Enrolment form
            // when Online was chosen — nudges the gateway step to launch
            // itself instead of making the Karyakarta click again.
            'autoPay'   => (bool) $this->request->getGet('auto')  && count($availableGateways) === 1,
        ]);
    }

    /**
     * Manual payment reconciliation — Dev Admin only. For an online
     * enrolment still sitting in awaiting_payment because the gateway's
     * webhook/return callback never reached the platform (a dropped or
     * late response under heavy load), even though the member's payment
     * genuinely went through at the gateway. Confirm the payment in the
     * Cashfree/Razorpay dashboard first — this form does not itself
     * verify anything with the gateway.
     */
    public function showManualReconcile($id)
    {
        $this->requireDevAdmin();
        $id = (int) $id;

        $enrolment = $this->authorize($id);
        if ($enrolment->isPaid() || $enrolment->status !== Enrolment::STATUS_AWAITING_PAYMENT) {
            return redirect()->to($this->nextStepUrl($enrolment))
                ->with('error', "This enrolment isn't awaiting an online payment, so there's nothing to reconcile.");
        }

        $member    = (new \App\Models\MemberModel())->find($enrolment->member_id);
        $programme = (new ProgrammeModel())->find($enrolment->programme_id);

        return view('enrolments/manual_reconcile', [
            'title'     => 'Manual Payment Reconciliation',
            'enrolment' => $enrolment,
            'member'    => $member,
            'programme' => $programme,
        ]);
    }

    public function manualReconcile($id)
    {
        $this->requireDevAdmin();
        $id = (int) $id;

        $enrolment = $this->authorize($id);
        if ($enrolment->isPaid() || $enrolment->status !== Enrolment::STATUS_AWAITING_PAYMENT) {
            return redirect()->to($this->nextStepUrl($enrolment))
                ->with('error', "This enrolment isn't awaiting an online payment, so there's nothing to reconcile.");
        }

        $gateway   = (string) $this->request->getPost('gateway');
        $reference = trim((string) $this->request->getPost('payment_reference'));
        $note      = trim((string) $this->request->getPost('note'));

        if (! in_array($gateway, ['cashfree', 'razorpay'], true)) {
            return redirect()->back()->withInput()->with('error', 'Select which gateway actually processed this payment.');
        }

        $this->service()->markPaidManually($enrolment, $gateway, $reference !== '' ? $reference : null, $note !== '' ? $note : null, $this->currentUser());

        return redirect()->to("/admin/enrolments/{$id}/receipt")
            ->with('success', 'Payment reconciled and receipt generated.');
    }

    /** Validates a posted gateway choice against what's actually available for this Prant, auto-picking the only option when there's just one. */
    private function resolveGatewayChoice(int $prantId, ?string $requested): ?string
    {
        $available = $this->service()->availableGatewaysForPrant($prantId);
        if ($available === []) {
            return null;
        }
        if (count($available) === 1) {
            return $available[0];
        }

        return in_array($requested, $available, true) ? $requested : null;
    }

      /** A payment link opened inside WhatsApp/Instagram's own in-app browser can't launch UPI app intents — see detect_inapp_browser(). */
    private function inAppBrowserInfo(): array
    {
        return detect_inapp_browser($this->request->getUserAgent()->getAgentString());
    }

    public function payUpi($id)
    {
        $id = (int) $id;

        $enrolment = $this->authorize($id);

        $gateway   = $this->resolveGatewayChoice($enrolment->prant_id, $this->request->getPost('gateway'));

        if (! $gateway) {
            return redirect()->to("/admin/enrolments/{$id}/payment")
                ->with('error', 'This Prant\'s payment gateway isn\'t configured yet. Please collect cash instead, or ask a Super Admin to set it up under Settings & Integrations.');
        }

       $order = $this->service()->createOnlineOrder(
            $enrolment,
            $gateway,
            site_url("admin/enrolments/{$id}/pay/return"),
            base_url("webhooks/{$gateway}/{$enrolment->prant_id}")
        );
        if (! $order) {
            return redirect()->to("/admin/enrolments/{$id}/payment")
                ->with('error', 'This Prant\'s payment gateway isn\'t configured yet. Please collect cash instead, or ask a Super Admin to set it up under Settings & Integrations.');
        }

        $t = \App\Libraries\Enrolment\I18n::t($enrolment->language);

        return view('enrolments/checkout', [
            'title'             => $t['completePaymentTitle'],
            'enrolment'         => $enrolment,
            't'                 => $t,
            'order'       => $order,
            'returnUrl'   => site_url("admin/enrolments/{$id}/pay/return"),
           // 'paymentSessionId'  => $order['payment_session_id'],
            'cashfreeEnv'       => ENVIRONMENT === 'production' ? 'production' : 'sandbox',
             'inAppBrowser'  => $this->inAppBrowserInfo(),
        ]);
    }

   public function payReturn($id)
    {
        $id = (int) $id;

        $enrolment = $this->authorize($id);

        if (! $enrolment->isPaid() && $enrolment->payment_gateway === 'razorpay' && $enrolment->razorpay_order_id) {
            $order = (new \App\Libraries\Razorpay\RazorpayClient())->fetchOrder($enrolment->prant_id, $enrolment->razorpay_order_id);
            if ($order && ($order['status'] ?? '') === 'paid') {
                $payments  = (new \App\Libraries\Razorpay\RazorpayClient())->fetchOrderPayments($enrolment->prant_id, $enrolment->razorpay_order_id);
                $paymentId = $payments['items'][0]['id'] ?? $order['id'];
                $this->service()->markRazorpayPaid($enrolment->razorpay_order_id, (string) $paymentId);
            }
        } elseif (! $enrolment->isPaid() && $enrolment->cashfree_order_id) {
            $order = (new \App\Libraries\Cashfree\CashfreeClient())->fetchOrder($enrolment->prant_id, $enrolment->cashfree_order_id);
            if ($order && ($order['order_status'] ?? '') === 'PAID') {
                $paymentId = $order['payments'][0]['cf_payment_id'] ?? ($order['cf_order_id'] ?? 'UNKNOWN');
                $this->service()->markCashfreePaid($enrolment->cashfree_order_id, (string) $paymentId);
            }
        }

        return redirect()->to("/admin/enrolments/{$id}/payment");
    }


    /** Sets up the Autopay mandate (Cashfree or Razorpay) for a recurring-donation enrolment. */
    public function payAutopay($id)
    {
        $id = (int) $id;

        $enrolment = $this->authorize($id);

        // A mandate was already started for this enrolment — send them
        // back to wait rather than creating a second, duplicate one.
        if ($enrolment->autopay_subscription_id) {
            return redirect()->to("/admin/enrolments/{$id}/payment");
        }

        $gateway = $this->resolveGatewayChoice($enrolment->prant_id, $this->request->getPost('gateway'));
        if (! $gateway) {
            return redirect()->to("/admin/enrolments/{$id}/payment")
                ->with('error', 'This Prant\'s payment gateway isn\'t configured yet. Ask a Super Admin to set it up under Settings & Integrations.');
        }

        $subscription = $this->service()->createAutopaySubscription(
            $enrolment,
            $gateway,
            site_url("admin/enrolments/{$id}/pay/autopay/return")
        );

        if (! $subscription) {
            return redirect()->to("/admin/enrolments/{$id}/payment")
                ->with('error', 'This Prant\'s payment gateway isn\'t configured yet. Ask a Super Admin to set it up under Settings & Integrations.');
        }

        $t = \App\Libraries\Enrolment\I18n::t($enrolment->language);

        return view('enrolments/autopay_checkout', [
            'title'        => $t['authorizeAutopay'],
            'enrolment'    => $enrolment,
            't'            => $t,
            'subscription' => $subscription,
            'returnUrl'    => site_url("admin/enrolments/{$id}/pay/autopay/return"),
            'cashfreeEnv'  => ENVIRONMENT === 'production' ? 'production' : 'sandbox',
             'inAppBrowser'  => $this->inAppBrowserInfo(),
        ]);
    }


 public function autopayReturn($id)
    {
        $id = (int) $id;

        $enrolment = $this->authorize($id);

        if (! $enrolment->isPaid() && $enrolment->autopay_subscription_id) {
            $subRow = (new \App\Models\AutopaySubscriptionModel())->find($enrolment->autopay_subscription_id);

            if ($subRow && $subRow->gateway === 'razorpay' && $subRow->razorpay_subscription_id) {
                $subscription = (new \App\Libraries\Razorpay\RazorpayClient())->fetchSubscription($enrolment->prant_id, $subRow->razorpay_subscription_id);
                if ($subscription && in_array($subscription['status'] ?? '', ['authenticated', 'active'], true)) {
                    $this->service()->activateAutopaySubscription('razorpay', $subRow->razorpay_subscription_id);
                }
            } elseif ($subRow && $subRow->cashfree_subscription_id) {
                $subscription = (new \App\Libraries\Cashfree\CashfreeClient())->fetchSubscription($enrolment->prant_id, $subRow->cashfree_subscription_id);
                if ($subscription && ($subscription['subscription_status'] ?? '') === 'ACTIVE') {
                    // Authorization only — no receipt yet. The first real
                    // charge (and its receipt) arrives as its own
                    // subscription-charged webhook, same as every month
                    // after it (see EnrolmentService::recordAutopayCharge()).
                    $this->service()->activateAutopaySubscription('cashfree', $subRow->cashfree_subscription_id);
                }
            }
        }

        return redirect()->to("/admin/enrolments/{$id}/payment");
    }

    public function payCash($id)
    {
        $id = (int) $id;

        $enrolment = $this->authorize($id);
        if ($enrolment->hasReceipt() || $enrolment->status === Enrolment::STATUS_CASH_COLLECTED) {
            return redirect()->to($this->nextStepUrl($enrolment));
        }

        $enrolment = $this->service()->markCashCollected($enrolment);

        return redirect()->to($this->nextStepUrl($enrolment));
    }

 /** Launches the Karyakarta's own gateway payment to remit Hithachintak cash the instant it's collected. */
    public function payRemit($id)
    {
        $id = (int) $id;
        $lang = (string) (session('ui_language') ?? 'en');
        $enrolment = $this->authorize($id);
        if ($enrolment->status !== Enrolment::STATUS_CASH_COLLECTED) {
            return redirect()->to($this->nextStepUrl($enrolment));
        }

        $gateway = $this->resolveGatewayChoice($enrolment->prant_id, $this->request->getGet('gateway'));
        if (! $gateway) {
            return redirect()->to("/admin/enrolments/{$id}/payment")
                ->with('error', 'This Prant\'s payment gateway isn\'t configured yet. Ask a Super Admin to set it up under Settings & Integrations before collecting Hithachintak cash.');
        }

        $order = $this->service()->createRemittanceOrder(
            $enrolment,
            $gateway,
            site_url("admin/enrolments/{$id}/remit/return"),
            base_url("webhooks/{$gateway}/{$enrolment->prant_id}")
        );

        if (! $order) {
            return redirect()->to("/admin/enrolments/{$id}/payment")
                ->with('error', 'This Prant\'s payment gateway isn\'t configured yet. Ask a Super Admin to set it up under Settings & Integrations before collecting Hithachintak cash.');
        }

        return view('enrolments/checkout', [
            'lang'              => $lang,
            't'                 => \App\Libraries\Enrolment\I18n::t($lang),
            'title'             => 'Remit cash via UPI',
            'enrolment'         => $enrolment,
            'order'             => $order,
            'returnUrl'         => site_url("admin/enrolments/{$id}/remit/return"),
            'cashfreeEnv'       => ENVIRONMENT === 'production' ? 'production' : 'sandbox',
              'inAppBrowser'  => $this->inAppBrowserInfo(),

        ]);
    }

    public function remitReturn($id)
    {
        $id = (int) $id;

        $enrolment = $this->authorize($id);

        if (! $enrolment->isPaid() && $enrolment->payment_gateway === 'razorpay' && $enrolment->razorpay_order_id) {
            $order = (new \App\Libraries\Razorpay\RazorpayClient())->fetchOrder($enrolment->prant_id, $enrolment->razorpay_order_id);
            if ($order && ($order['status'] ?? '') === 'paid') {
                $payments  = (new \App\Libraries\Razorpay\RazorpayClient())->fetchOrderPayments($enrolment->prant_id, $enrolment->razorpay_order_id);
                $paymentId = $payments['items'][0]['id'] ?? $order['id'];
                $this->service()->confirmRazorpayCashRemittance($enrolment->razorpay_order_id, (string) $paymentId);
            }
        } elseif (! $enrolment->isPaid() && $enrolment->cashfree_order_id) {
            $order = (new \App\Libraries\Cashfree\CashfreeClient())->fetchOrder($enrolment->prant_id, $enrolment->cashfree_order_id);
            if ($order && ($order['order_status'] ?? '') === 'PAID') {
                $paymentId = $order['payments'][0]['cf_payment_id'] ?? ($order['cf_order_id'] ?? 'UNKNOWN');
                $this->service()->confirmCashRemittance($enrolment->cashfree_order_id, (string) $paymentId);
            }
        }

        return redirect()->to("/admin/enrolments/{$id}/payment");
    }


    public function receipt($id)
    {
        $id = (int) $id;

        $enrolment = $this->authorize($id);
        if (! $enrolment->hasReceipt()) {
            return redirect()->to($this->nextStepUrl($enrolment));
        }

        $member       = (new \App\Models\MemberModel())->find($enrolment->member_id);
        $programme    = (new ProgrammeModel())->find($enrolment->programme_id);
        $prant        = (new PrantModel())->find($enrolment->prant_id);
        $collector    = (new \App\Models\UserModel())->find($enrolment->collected_by_user_id);
        $t            = \App\Libraries\Enrolment\I18n::t($enrolment->language);
        $trustName    = \App\Libraries\Enrolment\I18n::trustName($enrolment->language);
        $trustPan     = \App\Libraries\Enrolment\TrustInfo::PAN;
        $collectedBy  = $collector->name ?? '—';
        $householdRows = (new EnrolmentFamilyMemberModel())->householdRows($enrolment->id, $member);

        return view('enrolments/receipt', compact('enrolment', 'member', 'programme', 'prant', 't', 'trustName', 'trustPan', 'collectedBy', 'householdRows') + ['title' => 'Receipt']);
    }

    public function receiptPdf($id)
    {
        $id = (int) $id;

        $enrolment = $this->authorize($id);
        if (! $enrolment->hasReceipt()) {
            return redirect()->to($this->nextStepUrl($enrolment));
        }

        $generator = new \App\Libraries\Enrolment\ReceiptPdfGenerator();
        $cacheDir  = WRITEPATH . 'receipt_cache';
        $cachePath = $cacheDir . '/receipt-' . $enrolment->id . '.pdf';

        if (is_file($cachePath)) {
            $pdf = file_get_contents($cachePath);
        } else {
            $member    = (new \App\Models\MemberModel())->find($enrolment->member_id);
            $programme = (new ProgrammeModel())->find($enrolment->programme_id);
            $prant     = (new PrantModel())->find($enrolment->prant_id);
            $pdf       = $generator->generate($enrolment, $member, $programme, $prant);

            if (! is_dir($cacheDir)) {
                mkdir($cacheDir, 0755, true);
            }
            @file_put_contents($cachePath, $pdf);
        }

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $generator->filename($enrolment) . '"')
            ->setBody($pdf);
    }

    public function sendReceipt($id, string $channel)
    {
        $id = (int) $id;

        $enrolment = $this->authorize($id);
      //  print_r($enrolment); exit();
        if (! $enrolment->hasReceipt() || ! in_array($channel, ['whatsapp', 'email', 'sms'], true)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $sent = $this->service()->sendReceiptNotifications($enrolment, [$channel]);
        $ok   = $sent[$channel] ?? false;

        return redirect()->to("/admin/enrolments/{$id}/receipt")
            ->with($ok ? 'success' : 'error', $ok ? 'Receipt sent via ' . ucfirst($channel) . '.' : 'Could not send via ' . ucfirst($channel) . ' — check Settings & Integrations.');
    }

    /** Lists Autopay mandates — separate from the enrolments register since it's the pledge, not a single payment. */
    public function subscriptions()
    {
        $rows = (new \App\Models\AutopaySubscriptionModel())->scopedTo($this->currentUser())->withDetails()
            ->orderBy('autopay_subscriptions.created_at', 'DESC')->findAll();

        return view('enrolments/subscriptions', [
            'title'         => 'Autopay Subscriptions',
            'subscriptions' => $rows,
        ]);
    }

    public function exportCsv()
    {
        $model = $this->applyFilters((new EnrolmentModel())->scopedTo($this->currentUser())->withDetails());
        $rows  = $model->orderBy('enrolments.created_at', 'DESC')->findAll();

        $filename = 'enrolments-' . date('Y-m-d') . '.csv';
        $out = fopen('php://temp', 'w+');
        fputcsv($out, ['Receipt No', 'Member', 'Phone', 'Programme', 'Prant', 'Jila', 'Prakhand', 'Karyakarta', 'Amount', 'Mode', 'Status', 'Date']);
        foreach ($rows as $r) {
            fputcsv($out, [
                $r->receipt_no, $r->member_name, $r->member_phone, $r->programme_name,
                $r->prant_name, $r->jila_name, $r->prakhand_name, $r->karyakarta_name,
                $r->amount, $r->payment_mode, $r->status, $r->created_at,
            ]);
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $this->response
            ->setHeader('Content-Type', 'text/csv')
            ->setHeader('Content-Disposition', "attachment; filename=\"{$filename}\"")
            ->setBody($csv);
    }

    private function nextStepUrl(Enrolment $enrolment): string
    {
        return match ($enrolment->status) {
            Enrolment::STATUS_OTP_PENDING => "/admin/enrolments/{$enrolment->id}/confirm-cash",
            Enrolment::STATUS_CASH_COLLECTED => "/admin/enrolments/{$enrolment->id}/remit",
            Enrolment::STATUS_CHEQUE_PENDING_CLEARANCE => "/admin/enrolments/{$enrolment->id}/cheque-acknowledgement",
            default => $enrolment->hasReceipt() ? "/admin/enrolments/{$enrolment->id}/receipt" : "/admin/enrolments/{$enrolment->id}/payment",
        };
    }
}
