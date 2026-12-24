<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Entities\Enrolment;
use App\Entities\User;
use App\Libraries\Rbac\LocationScope;
use App\Models\CashRemittanceModel;
use App\Models\EnrolmentFamilyMemberModel;
use App\Models\EnrolmentModel;
use App\Models\JilaModel;
use App\Models\PrakhandModel;
use App\Models\PrantModel;
use App\Models\ProgrammeModel;
use App\Models\ReportTemplateModel;
use App\Models\UserModel;
use Mpdf\Mpdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReportController extends BaseController
{
    /** Every field a report can include — key => column selected by EnrolmentModel::withDetails(), or synthesized by expandWithFamilyMembers(). */
    private const FIELD_CATALOG = [
        'receipt_no'      => 'Receipt No',
        'member_name'     => 'Member Name',
        'member_type'     => 'Member Type',
        'member_phone'    => 'Member Phone',
        'member_email'    => 'Member Email',
        'member_pan'      => 'Member PAN',
        'programme_name'  => 'Programme',
        'prant_name'      => 'Prant',
        'jila_name'       => 'Jila',
        'prakhand_name'   => 'Prakhand',
        'karyakarta_name' => 'Karyakarta',
        'amount'          => 'Amount',
        'payment_mode'    => 'Payment Mode',
        'status'          => 'Status',
        'language'        => 'Language',
        'created_at'      => 'Enrolled On',
        'paid_at'         => 'Paid On',
    ];

    private const DEFAULT_FIELDS = [
        'receipt_no', 'member_name', 'member_type', 'programme_name', 'prant_name', 'jila_name',
        'karyakarta_name', 'amount', 'payment_mode', 'status', 'created_at',
    ];

    private const FILTER_KEYS = ['q', 'programme', 'status', 'mode', 'from', 'to', 'prant_id', 'jila_id', 'prakhand_id', 'karyakarta_id', 'karyakarta_phone', 'ayam'];

    /**
     * Mpdf has to hold the whole document's HTML in memory before it can
     * render — unlike CSV/Excel (which write each row straight to the
     * output stream as streamReportRows() yields it), there's no way to
     * keep this bounded for an arbitrarily large filtered set. A full,
     * campaign-wide export has enough enrolments to exhaust even the
     * raised 512M limit below and crash with a fatal error, which the
     * admin only ever sees as the generic Whoops page. Measured in
     * enrolments (pre family-expansion) since that's a cheap COUNT —
     * comfortably covers a single Prant/Jila/Prakhand's worth, while still
     * catching the "export everything" click that actually crashes.
     */
    private const PDF_EXPORT_LIMIT = 3000;

    /** A filter GET param applied identically to the list, its totals, and every export format, so all four always agree. */
    private function applyFilters($model)
    {
        $get = $this->request->getGet();

        if (! empty($get['programme'])) {
            $model->where('programmes.code', $get['programme']);
        }
        if (! empty($get['status'])) {
            $model->where('enrolments.status', $get['status']);
        } else {
            $model->whereIn('enrolments.status', Enrolment::RECEIPTED_STATUSES);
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
        if (! empty($get['prant_id'])) {
            $model->where('enrolments.prant_id', $get['prant_id']);
        }
        if (! empty($get['jila_id'])) {
            $model->where('enrolments.jila_id', $get['jila_id']);
        }
        if (! empty($get['prakhand_id'])) {
            $model->where('enrolments.prakhand_id', $get['prakhand_id']);
        }
        if (! empty($get['karyakarta_id'])) {
            $model->where('enrolments.collected_by_user_id', $get['karyakarta_id']);
        }
        // Separate from karyakarta_id (that dropdown only lists
        // role=Karyakarta users — an Admin who personally collected an
        // enrolment outside their own location wouldn't appear in it at
        // all). Matching on the collecting user's phone instead finds
        // anyone's collections regardless of role, same LIKE pattern as
        // the member-phone half of the free-text q search below.
        if (! empty($get['karyakarta_phone'])) {
            $model->like('users.phone', trim($get['karyakarta_phone']));
        }
        // Ayam is a Karyakarta-only profile field (null for Admin-tier
        // collectors), so this naturally only ever matches enrolments
        // collected by a Karyakarta in that Ayam — consistent with what
        // the field actually means.
        if (! empty($get['ayam'])) {
            $model->where('users.ayam', $get['ayam']);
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

    private function selectedFields(): array
    {
        $requested = $this->request->getGet('fields');
        if (! is_array($requested) || ! $requested) {
            return self::DEFAULT_FIELDS;
        }

        $valid = array_values(array_intersect(array_keys(self::FIELD_CATALOG), $requested));

        return $valid ?: self::DEFAULT_FIELDS;
    }

    /**
     * Streams every row (one per person — head of family, then each
     * family member) in DB-side batches of 200 enrolments, calling $sink
     * once per row. Keeps peak PHP memory bounded to one batch's worth
     * instead of materializing the whole filtered set as one array of
     * cloned Entity objects — across a campaign this size (tens of
     * thousands of Hithachintak enrolments), that array, doubled by
     * expandWithFamilyMembers() turning every enrolment into multiple
     * rows, is exactly what exhausts the 128MB memory limit on export.
     *
     * Hand-rolled LIMIT/OFFSET rather than the framework's own Model::
     * chunk() — that method has long-standing reports of returning plain
     * stdClass instead of the model's Entity class, and of pagination
     * not interacting safely with orderBy() (risking rows silently
     * skipped or duplicated across batch boundaries). created_at alone
     * isn't a unique sort key — two enrolments can share the same
     * second — so id is added as an explicit tiebreaker to keep this
     * loop's own pagination deterministic.
     */
    private function streamReportRows($actor, callable $sink): void
    {
        $batchSize = 200;
        $offset    = 0;

        while (true) {
            $chunk = $this->applyFilters((new EnrolmentModel())->scopedTo($actor)->withDetails())
                ->orderBy('enrolments.created_at', 'DESC')
                ->orderBy('enrolments.id', 'DESC')
                ->findAll($batchSize, $offset);

            if (! $chunk) {
                break;
            }

            foreach ($this->expandWithFamilyMembers($chunk) as $row) {
                $sink($row);
            }

            if (count($chunk) < $batchSize) {
                break;
            }

            $offset += $batchSize;
        }
    }

    /**
     * Collects every streamed row into one array — only for exportPdf(),
     * since Mpdf needs the whole HTML string built up front regardless;
     * CSV and Excel write each row out as it streams, never holding the
     * full set in memory at once (see exportCsv()/exportExcel()).
     */
    private function collectReportRows($actor): array
    {
        $rows = [];
        $this->streamReportRows($actor, static function ($row) use (&$rows) {
            $rows[] = $row;
        });

        return $rows;
    }

    /**
     * One row per person instead of one row per enrolment — the head of
     * family's own row, followed by one additional row per family member
     * added at the same sitting. Every enrolment-level column (receipt_no,
     * programme, location, Karyakarta, status, dates) is shared/duplicated
     * across all of a group's rows, since they're genuinely one
     * transaction/receipt covering several people — member_name/
     * member_phone/member_type/amount vary per row. Family members have
     * no email/PAN of their own, so those columns come back blank on
     * their rows.
     *
     * Amount is split evenly across the group (for Hithachintak this
     * lands exactly on the per-head rate, since that's how the amount was
     * computed in the first place — see EnrolmentService::start()) rather
     * than repeating the full enrolment amount on every row, which would
     * make a spreadsheet SUM() of the Amount column overcount by however
     * many family members exist. Equal division can leave a rounding
     * remainder (e.g. ₹100 / 3 = ₹33.33, and 3 × ₹33.33 = ₹99.99) — the
     * head of family's row absorbs that remainder, so the group's rows
     * always add back up to exactly the original amount.
     *
     * @param list<\App\Entities\Enrolment> $rows
     * @return list<\App\Entities\Enrolment>
     */
    private function expandWithFamilyMembers(array $rows): array
    {
        if (! $rows) {
            return $rows;
        }

        $ids     = array_map(static fn ($row) => $row->id, $rows);
        $grouped = (new EnrolmentFamilyMemberModel())->forEnrolments($ids);

        $expanded = [];
        foreach ($rows as $row) {
            $members   = $grouped[$row->id] ?? [];
            $headCount = 1 + count($members);
            $total     = (float) $row->amount;
            $share     = $headCount > 1 ? round($total / $headCount, 2) : $total;

            $row->member_type = 'Head of Family';
            $row->amount      = $headCount > 1 ? round($total - $share * ($headCount - 1), 2) : $total;
            $expanded[]        = $row;

            foreach ($members as $fm) {
                $familyRow               = clone $row;
                $familyRow->member_type  = 'Family Member';
                $familyRow->member_name  = trim((string) ($fm['name'] ?? ''));
                $familyRow->member_phone = $fm['contact_number'] ?? null;
                $familyRow->member_email = null;
                $familyRow->member_pan   = null;
                $familyRow->amount       = $share;
                $expanded[]              = $familyRow;
            }
        }

        return $expanded;
    }

    public function index()
    {
        $actor = $this->currentUser();

        // A saved template redirects to its own filters+fields as a plain
        // query string, so the resulting URL stays a normal, bookmarkable
        // report link rather than a second code path through this action.
        $templateId = $this->request->getGet('template');
        if ($templateId) {
            $tpl = (new ReportTemplateModel())->find((int) $templateId);
            if ($tpl && (int) $tpl['user_id'] === $actor->id) {
                $query           = (array) json_decode($tpl['filters_json'], true);
                $query['fields'] = (array) json_decode($tpl['fields_json'], true);

                return redirect()->to('/admin/reports?' . http_build_query($query));
            }
        }

        $model = $this->applyFilters((new EnrolmentModel())->scopedTo($actor)->withDetails());
        $rows  = $model->orderBy('enrolments.created_at', 'DESC')->paginate(25);
        $pager = $model->pager;

        $rows = $this->expandWithFamilyMembers($rows);

        // CAMPAIGN LITE MODE — the KPI/reconciliation blocks below (amount
        // totals, person headcount, cash-remitted reconciliation) are each
        // an extra query beyond the one the page actually needs (the
        // paginated, family-expanded list above). Hidden and left at
        // cheap defaults unless "Show counts" (?showcounts=1) is clicked
        // — nothing auto-runs these on every page load, only an explicit
        // click.
        $totalAmount   = 0.0;
        $cashCollected = 0.0;
        $totalPersons  = $pager->getTotal();
        $remitted      = 0.0;
        $showCounts    = (bool) $this->request->getGet('showcounts');

        if ($showCounts) {
            $sums = $this->applyFilters((new EnrolmentModel())->scopedTo($actor)->joinDetails())
                ->select('
                    SUM(enrolments.amount) AS total_amount,
                    SUM(CASE WHEN enrolments.payment_mode = "cash" THEN enrolments.amount ELSE 0 END) AS cash_amount
                ', false)
                ->first();
            $totalAmount   = (float) ($sums?->total_amount ?? 0);
            $cashCollected = (float) ($sums?->cash_amount ?? 0);

            $headcount = $this->applyFilters((new EnrolmentModel())->scopedTo($actor)->joinDetails())
                ->join('enrolment_family_members efm', 'efm.enrolment_id = enrolments.id', 'left')
                ->select('COUNT(DISTINCT enrolments.id) AS enrolment_count, COUNT(efm.id) AS family_count', false)
                ->first();
            $totalPersons = (int) ($headcount->enrolment_count ?? 0) + (int) ($headcount->family_count ?? 0);

            // asArray() avoids hydrating every distinct row as a full
            // Entity object (EnrolmentModel's default return type) just to
            // read one bare column — with no filters narrowing this for a
            // Super/Dev Admin, that was enough rows across weeks of
            // campaign history to exhaust the memory limit outright.
            $userIds = array_column(
                $this->applyFilters((new EnrolmentModel())->scopedTo($actor)->joinDetails())
                    ->select('enrolments.collected_by_user_id')->distinct()->asArray()->findAll(),
                'collected_by_user_id'
            );
            $remitted = $userIds === [] ? 0.0 : (float) ((new CashRemittanceModel())
                ->whereIn('user_id', $userIds)->where('status', 'remitted')
                ->selectSum('amount')->first()['amount'] ?? 0);
        }

        $get = $this->request->getGet();

        return view('reports/index', [
            'title'         => 'Reports',
            'rows'          => $rows,
            'pager'         => $pager,
            'totalCount'    => $pager->getTotal(),
            'totalPersons'  => $totalPersons,
            'showCounts'    => $showCounts,
            'totalAmount'   => $totalAmount,
            'programmes'    => (new ProgrammeModel())->active(),
            'prants'        => (new PrantModel())->orderBy('name', 'ASC')->findAll(),
            'jilas'         => ! empty($get['prant_id']) ? (new JilaModel())->forPrant((int) $get['prant_id']) : [],
            'prakhands'     => ! empty($get['jila_id']) ? (new PrakhandModel())->forJila((int) $get['jila_id']) : [],
            'karyakartas'   => (new UserModel())->visibleTo($actor)->where('role', User::ROLE_KARYAKARTA)->orderBy('name', 'ASC')->findAll(),
            'ayams'         => UsersController::AYAMS,
            'templates'     => (new ReportTemplateModel())->forUser($actor->id),
            'fieldCatalog'  => self::FIELD_CATALOG,
            'fields'        => $this->selectedFields(),
            'cashCollected' => $cashCollected,
            'remitted'      => $remitted,
            'outstanding'   => max(0, $cashCollected - $remitted),
            // Export is a Super Admin/Dev Admin-only action — every
            // other role can view, filter and save templates on this
            // page, but cannot download the underlying data. See the
            // matching guard in exportCsv()/exportExcel()/exportPdf().
            'canExport'     => $actor->hasGlobalAccess() || $actor->role === User::ROLE_KENDREEYA_ADMIN,
        ]);
    }

    /**
     * A leaderboard-style Hithachintak summary for one Prant — total
     * headcount per Jila/Prakhand (rolling up to a Jila subtotal) plus
     * each Prakhand's single highest-collecting Karyakarta, cumulative
     * up to a chosen date. Deliberately separate from the main Reports
     * list above: a rollup-and-leaderboard shape, not a flat filtered
     * row list, so it doesn't fit applyFilters()/FIELD_CATALOG at all.
     *
     * Every Jila/Prakhand under the Prant is shown even with zero
     * enrolments so far (left-joined from the location tables, not
     * derived from which ones happen to appear in the enrolment data),
     * matching how this has always been reported manually.
     */
    public function hithachintakSummary()
    {
        $actor = $this->currentUser();

        $prantModel = new PrantModel();
        if ($actor->hasGlobalAccess()) {
            $prants = $prantModel->orderBy('name', 'ASC')->findAll();
        } else {
            $prantIds = LocationScope::prantIds($actor);
            $prants   = $prantIds === null
                ? $prantModel->orderBy('name', 'ASC')->findAll()
                : $prantModel->whereIn('id', $prantIds)->orderBy('name', 'ASC')->findAll();
        }

        $prantId = (int) ($this->request->getGet('prant_id') ?: ($prants[0]['id'] ?? 0));
        $asOf    = (string) ($this->request->getGet('as_of') ?: date('Y-m-d'));

        $jilaGroups = [];
        $grandTotal = 0;

        if ($prantId) {
            // Every Prakhand under this Prant, grouped under its Jila —
            // the skeleton the counts below get layered onto, so a
            // Prakhand with zero enrolments still gets its own 0 row.
            $locations = db_connect()->table('prakhands pk')
                ->select('pk.id AS prakhand_id, pk.name AS prakhand_name, j.id AS jila_id, j.name AS jila_name')
                ->join('jilas j', 'j.id = pk.jila_id')
                ->where('j.prant_id', $prantId)
                ->orderBy('j.name', 'ASC')
                ->orderBy('pk.name', 'ASC')
                ->get()->getResultArray();

            foreach ($locations as $loc) {
                $jilaId = (int) $loc['jila_id'];
                if (! isset($jilaGroups[$jilaId])) {
                    $jilaGroups[$jilaId] = ['jila_name' => $loc['jila_name'], 'total' => 0, 'prakhands' => []];
                }
                $jilaGroups[$jilaId]['prakhands'][(int) $loc['prakhand_id']] = [
                    'prakhand_name' => $loc['prakhand_name'],
                    'count'         => 0,
                    'top_name'      => '—',
                    'top_count'     => 0,
                ];
            }

            $hcProgramme = (new ProgrammeModel())->byCode('hc');

            if ($hcProgramme) {
                // One row per Prakhand+collector — summed for that
                // Prakhand's own total, and the single largest one is its
                // "Highest Individual". Heads + family members, same
                // counting convention as every other Hithachintak
                // headcount figure in this app.
                $perCollector = (new EnrolmentModel())
                    ->select('enrolments.prakhand_id, enrolments.collected_by_user_id, users.name AS karyakarta_name,
                        COUNT(DISTINCT enrolments.id) AS enrolment_count, COUNT(efm.id) AS family_count', false)
                    ->join('users', 'users.id = enrolments.collected_by_user_id')
                    ->join('enrolment_family_members efm', 'efm.enrolment_id = enrolments.id', 'left')
                    ->where('enrolments.programme_id', $hcProgramme['id'])
                    ->where('enrolments.prant_id', $prantId)
                    ->whereIn('enrolments.status', Enrolment::RECEIPTED_STATUSES)
                    ->where('enrolments.created_at <=', $asOf . ' 23:59:59')
                    ->groupBy('enrolments.prakhand_id, enrolments.collected_by_user_id')
                    ->findAll();

                foreach ($perCollector as $row) {
                    $prakhandId = (int) $row->prakhand_id;
                    $jilaId     = null;
                    foreach ($jilaGroups as $jId => $group) {
                        if (isset($group['prakhands'][$prakhandId])) {
                            $jilaId = $jId;
                            break;
                        }
                    }
                    if ($jilaId === null) {
                        continue; // a Prakhand outside this Prant's own location tree — shouldn't happen, but never crash the report over it
                    }

                    $count = (int) $row->enrolment_count + (int) $row->family_count;

                    $jilaGroups[$jilaId]['prakhands'][$prakhandId]['count'] += $count;
                    $jilaGroups[$jilaId]['total'] += $count;

                    if ($count > $jilaGroups[$jilaId]['prakhands'][$prakhandId]['top_count']) {
                        $jilaGroups[$jilaId]['prakhands'][$prakhandId]['top_name']  = $row->karyakarta_name;
                        $jilaGroups[$jilaId]['prakhands'][$prakhandId]['top_count'] = $count;
                    }
                }
            }

            foreach ($jilaGroups as $group) {
                $grandTotal += $group['total'];
            }
        }

        return view('reports/hithachintak_summary', [
            'title'      => 'Hithachintak Summary',
            'prants'     => $prants,
            'prantId'    => $prantId,
            'asOf'       => $asOf,
            'jilaGroups' => $jilaGroups,
            'grandTotal' => $grandTotal,
        ]);
    }

    /**
     * National leaderboard — every Prant ranked by cumulative Hithachintak
     * headcount (heads + family members) as of a chosen date+time cutoff.
     * Unrestricted across every Prant, unlike every other report in this
     * app, which is always scoped to the actor's own hierarchy — Super
     * Admin/Dev Admin only, since no other role has ever had cross-Prant
     * visibility here. Every Prant is shown even at zero count, matching
     * how this has always been reported manually (see the "Total Bharat"
     * example this was built from).
     */
    public function nationalLeaderboard()
    {
        $actor = $this->currentUser();
        if (! $actor->hasGlobalAccess()) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        // datetime-local gives "YYYY-MM-DDTHH:MM" — normalize to a real
        // datetime for the query, and keep the raw value for re-filling
        // the <input> on redisplay.
        $asOf   = (string) ($this->request->getGet('as_of') ?: date('Y-m-d\TH:i'));
        $cutoff = str_replace('T', ' ', $asOf) . ':00';

        $prants = (new PrantModel())->orderBy('name', 'ASC')->findAll();

        $counts      = [];
        $hcProgramme = (new ProgrammeModel())->byCode('hc');

        if ($hcProgramme) {
            $rows = (new EnrolmentModel())
                ->select('enrolments.prant_id, COUNT(DISTINCT enrolments.id) AS enrolment_count, COUNT(efm.id) AS family_count', false)
                ->join('enrolment_family_members efm', 'efm.enrolment_id = enrolments.id', 'left')
                ->where('enrolments.programme_id', $hcProgramme['id'])
                ->whereIn('enrolments.status', Enrolment::RECEIPTED_STATUSES)
                ->where('enrolments.created_at <=', $cutoff)
                ->groupBy('enrolments.prant_id')
                ->findAll();

            foreach ($rows as $row) {
                $counts[(int) $row->prant_id] = (int) $row->enrolment_count + (int) $row->family_count;
            }
        }

        $leaderboard = [];
        foreach ($prants as $p) {
            $leaderboard[] = ['name' => $p['name'], 'count' => $counts[(int) $p['id']] ?? 0];
        }

        usort($leaderboard, static fn ($a, $b) => $b['count'] <=> $a['count']);

        $grandTotal = array_sum(array_column($leaderboard, 'count'));

        return view('reports/national_leaderboard', [
            'title'       => 'Hithachintak National Leaderboard',
            'asOf'        => $asOf,
            'leaderboard' => $leaderboard,
            'grandTotal'  => $grandTotal,
        ]);
    }

    /**
     * A single-page "360° Management Dashboard" — KPI tiles, Prant-wise
     * and Jila-wise breakdowns, Top 5 Karyakartas, a 7-day daily trend,
     * payment/member mix, and a short derived-text snapshot. Super
     * Admin/Dev Admin/Kendreeya Admin only (not scoped to any one
     * Prant/Jila the way every other role's own view already is —
     * exactly the two roles with a reason to see the whole picture at
     * once). Covers every programme, not just Hithachintak, since
     * "Total Enrolments"/"Amount Recorded" here mean the organization's
     * whole register, same default scope as the main Reports list.
     * Every figure is as of a chosen date (defaults to today) — a
     * cumulative cutoff, same convention as the Hithachintak Summary and
     * National Leaderboard reports.
     */
    public function managementDashboard()
    {
        $actor = $this->currentUser();
        if (! $actor->hasGlobalAccess() && $actor->role !== User::ROLE_KENDREEYA_ADMIN) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $asOf    = (string) ($this->request->getGet('as_of') ?: date('Y-m-d'));
        $cutoff  = $asOf . ' 23:59:59';
        $programmes = (new ProgrammeModel())->active();

        // Empty = every programme (the dashboard's original scope);
        // otherwise narrows every figure below to just this one.
        $programmeCode = (string) ($this->request->getGet('programme') ?? '');
        $programmeId   = null;
        if ($programmeCode !== '') {
            $matched     = (new ProgrammeModel())->byCode($programmeCode);
            $programmeId = $matched['id'] ?? null;
        }

        // A fresh query builder per aggregate below — chaining further
        // calls onto one already-executed EnrolmentModel instance carries
        // its prior WHERE/GROUP BY state into the next query.
        $receipted = static function () use ($cutoff, $programmeId) {
            $q = (new EnrolmentModel())
                ->whereIn('status', Enrolment::RECEIPTED_STATUSES)
                ->where('created_at <=', $cutoff);
            if ($programmeId) {
                $q->where('programme_id', $programmeId);
            }

            return $q;
        };

        $totalEnrolments = $receipted()->countAllResults();
        $paidRecords     = $receipted()->where('status', Enrolment::STATUS_PAID)->countAllResults();
        $remittedRecords = $receipted()->where('status', Enrolment::STATUS_REMITTED)->countAllResults();

        $sums        = $receipted()->selectSum('amount')->asArray()->first();
        $totalAmount = (float) ($sums['amount'] ?? 0);

        // Family-member count via a join, never by pulling every
        // enrolment id into PHP first and posting it back as a giant
        // whereIn() — exactly the pattern that's already crashed this
        // report once on a large unfiltered set (see the Dec 2026 Show
        // counts/Export PDF memory incident). Computed up front (moved
        // from further down) so every figure below — the KPI tiles, the
        // Prant/Karyakarta/Jila breakdowns, the daily trend — can use the
        // same "heads + family members" headcount convention every other
        // report in this app already uses, not bare enrolment-row counts.
        $familyMemberCount = (int) ($receipted()
            ->join('enrolment_family_members efm', 'efm.enrolment_id = enrolments.id', 'left')
            ->selectCount('efm.id', 'cnt')
            ->asArray()->first()['cnt'] ?? 0);
        $totalPersons = $totalEnrolments + $familyMemberCount;

        // asArray() throughout this method — every one of these is an
        // aggregate (COUNT/SUM/GROUP BY), so the result set itself is
        // always small regardless of how many enrolments underlie it, but
        // there's no reason to hydrate a plain aggregate row as a full
        // Enrolment entity either.
        $karyakartaIds   = array_column($receipted()->select('collected_by_user_id')->distinct()->asArray()->findAll(), 'collected_by_user_id');
        $karyakartaCount = count(array_filter($karyakartaIds));

        $jilaIdsPresent = array_column($receipted()->where('jila_id IS NOT NULL')->select('jila_id')->distinct()->asArray()->findAll(), 'jila_id');
        $jilaCount      = count($jilaIdsPresent);

        // Prant-wise, Top Karyakartas and Top Jilas all count heads +
        // family members per group (not just enrolment rows) — one join
        // per group-by, combined in PHP, since the combined figure (not
        // a single SQL column) is what each is ranked and sliced to top 5
        // by. Every Prant/Karyakarta/Jila in scope is still fetched in
        // one query each (cardinality bounded by how many distinct
        // Prants/Karyakartas/Jilas exist, not by enrolment volume), so
        // this stays a small, safe result set regardless of campaign size.
        $prantRows = $receipted()
            ->join('enrolment_family_members efm', 'efm.enrolment_id = enrolments.id', 'left')
            ->select('enrolments.prant_id, COUNT(DISTINCT enrolments.id) AS enrolment_count, COUNT(efm.id) AS family_count', false)
            ->groupBy('enrolments.prant_id')
            ->asArray()->findAll();
        $prantNames = array_column((new PrantModel())->findAll(), 'name', 'id');
        $prantWise  = [];
        foreach ($prantRows as $row) {
            $prantWise[] = [
                'name'  => $prantNames[$row['prant_id']] ?? 'Unknown',
                'count' => (int) $row['enrolment_count'] + (int) $row['family_count'],
            ];
        }
        usort($prantWise, static fn ($a, $b) => $b['count'] <=> $a['count']);
        $topPrants = [];
        foreach (array_slice($prantWise, 0, 5) as $row) {
            $topPrants[] = $row + ['percent' => $totalPersons ? round($row['count'] / $totalPersons * 100, 1) : 0.0];
        }

        $karyakartaRows = $receipted()
            ->join('enrolment_family_members efm', 'efm.enrolment_id = enrolments.id', 'left')
            ->select('enrolments.collected_by_user_id, COUNT(DISTINCT enrolments.id) AS enrolment_count, COUNT(efm.id) AS family_count', false)
            ->where('enrolments.collected_by_user_id IS NOT NULL')
            ->groupBy('enrolments.collected_by_user_id')
            ->asArray()->findAll();
        $userNames = $karyakartaRows
            ? array_column((new UserModel())->whereIn('id', array_column($karyakartaRows, 'collected_by_user_id'))->findAll(), 'name', 'id')
            : [];
        $karyakartaWise = [];
        foreach ($karyakartaRows as $row) {
            $karyakartaWise[] = [
                'name'  => $userNames[$row['collected_by_user_id']] ?? 'Unknown',
                'count' => (int) $row['enrolment_count'] + (int) $row['family_count'],
            ];
        }
        usort($karyakartaWise, static fn ($a, $b) => $b['count'] <=> $a['count']);
        $topKaryakartas = array_slice($karyakartaWise, 0, 5);

        $jilaRows = $receipted()
            ->join('enrolment_family_members efm', 'efm.enrolment_id = enrolments.id', 'left')
            ->select('enrolments.jila_id, COUNT(DISTINCT enrolments.id) AS enrolment_count, COUNT(efm.id) AS family_count', false)
            ->where('enrolments.jila_id IS NOT NULL')
            ->groupBy('enrolments.jila_id')
            ->asArray()->findAll();
        $jilaNamesTop = $jilaRows
            ? array_column((new JilaModel())->whereIn('id', array_column($jilaRows, 'jila_id'))->findAll(), 'name', 'id')
            : [];
        $jilaWise = [];
        foreach ($jilaRows as $row) {
            $jilaWise[] = [
                'name'  => $jilaNamesTop[$row['jila_id']] ?? 'Unknown',
                'count' => (int) $row['enrolment_count'] + (int) $row['family_count'],
            ];
        }
        usort($jilaWise, static fn ($a, $b) => $b['count'] <=> $a['count']);
        $topJilas = array_slice($jilaWise, 0, 5);

        // Daily trend, the 7 calendar days ending on $asOf — each day's
        // own bounded range, not a GROUP BY DATE() over the whole table.
        // Also heads + family members, same convention as above.
        $trend = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = date('Y-m-d', strtotime($asOf . " -{$i} days"));
            $q   = (new EnrolmentModel())
                ->whereIn('status', Enrolment::RECEIPTED_STATUSES)
                ->where('created_at >=', $day . ' 00:00:00')
                ->where('created_at <=', $day . ' 23:59:59');
            if ($programmeId) {
                $q->where('programme_id', $programmeId);
            }
            $dayRow = $q->join('enrolment_family_members efm', 'efm.enrolment_id = enrolments.id', 'left')
                ->select('COUNT(DISTINCT enrolments.id) AS enrolment_count, COUNT(efm.id) AS family_count', false)
                ->asArray()->first();
            $dayCount = (int) ($dayRow['enrolment_count'] ?? 0) + (int) ($dayRow['family_count'] ?? 0);
            $trend[]  = ['date' => $day, 'label' => date('d M', strtotime($day)), 'count' => $dayCount];
        }

        $modeRows  = $receipted()->select('enrolments.payment_mode, COUNT(*) AS cnt', false)->groupBy('enrolments.payment_mode')->asArray()->findAll();
        $upiCount  = 0;
        $cashCount = 0;
        foreach ($modeRows as $row) {
            if ($row['payment_mode'] === 'cash') {
                $cashCount += (int) $row['cnt'];
            } else {
                $upiCount += (int) $row['cnt'];
            }
        }

        $blankCount = $receipted()
            ->groupStart()->where('jila_id', null)->orWhere('collected_by_user_id', null)->groupEnd()
            ->countAllResults();

        $peakDay = null;
        foreach ($trend as $d) {
            if ($peakDay === null || $d['count'] > $peakDay['count']) {
                $peakDay = $d;
            }
        }

        return view('reports/management_dashboard', [
            'title'             => 'Management Dashboard',
            'asOf'              => $asOf,
            'programmes'        => $programmes,
            'programmeCode'     => $programmeCode,
            'totalEnrolments'   => $totalEnrolments,
            'totalPersons'      => $totalPersons,
            'paidRecords'       => $paidRecords,
            'remittedRecords'   => $remittedRecords,
            'totalAmount'       => $totalAmount,
            'karyakartaCount'   => $karyakartaCount,
            'jilaCount'         => $jilaCount,
            'topPrants'         => $topPrants,
            'topKaryakartas'    => $topKaryakartas,
            'topJilas'          => $topJilas,
            'trend'             => $trend,
            'upiCount'          => $upiCount,
            'cashCount'         => $cashCount,
            'headCount'         => $totalEnrolments,
            'familyMemberCount' => $familyMemberCount,
            'topPrant'          => $topPrants[0] ?? null,
            'peakDay'           => $peakDay,
            'blankCount'        => $blankCount,
        ]);
    }

    /**
     * Surfaces every real merchant account (identified by its own
     * provider+merchant_id — stored in plaintext already, app_id/
     * secret_key are the only encrypted fields, so this never touches
     * Vault::decrypt() at all) that more than one Prant's gateway_
     * credentials row currently points at — exactly the "Prant A's own
     * gateway wasn't active yet, so it was temporarily set up to collect
     * through Prant B's real merchant account" situation. For each such
     * shared account, shows every sharing Prant's own total collected
     * through that gateway, side by side, so whoever reconciles the
     * settlement can see what's owed to which Prant.
     *
     * This still only reports the CURRENT sharing state, not a past one
     * — if a Prant's credentials have already been switched back to its
     * own, it won't show up here anymore even though it shared an
     * account earlier. SettingsController::savePayment() now logs each
     * save's merchant_id/environment before and after (see its own
     * audit entry), so a past window can be reconstructed from
     * audit_log directly when needed — this report itself doesn't do
     * that lookup. Super Admin/Dev Admin only — this
     * is settlement/reconciliation information, not a general report.
     */
    public function sharedGatewayAccounts()
    {
        $actor = $this->currentUser();
        if (! $actor->hasGlobalAccess()) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $asOf   = (string) ($this->request->getGet('as_of') ?: date('Y-m-d'));
        $cutoff = $asOf . ' 23:59:59';

        $allCreds = (new \App\Models\GatewayCredentialModel())
            ->where('merchant_id IS NOT NULL')
            ->where('merchant_id !=', '')
            ->findAll();

        $groups = [];
        foreach ($allCreds as $row) {
            $key = $row['provider'] . '|' . $row['merchant_id'];
            $groups[$key]['provider']     = $row['provider'];
            $groups[$key]['merchant_id']  = $row['merchant_id'];
            $groups[$key]['prant_ids'][]  = (int) $row['prant_id'];
        }

        $sharedGroups = array_values(array_filter(
            $groups,
            static fn ($g) => count(array_unique($g['prant_ids'])) > 1
        ));

        $prantNames = array_column((new PrantModel())->findAll(), 'name', 'id');

        $report = [];
        foreach ($sharedGroups as $g) {
            $rows = [];
            foreach (array_unique($g['prant_ids']) as $pid) {
                $sum = (new EnrolmentModel())
                    ->whereIn('status', Enrolment::RECEIPTED_STATUSES)
                    ->where('prant_id', $pid)
                    ->where('payment_gateway', $g['provider'])
                    ->where('created_at <=', $cutoff)
                    ->selectSum('amount')
                    ->asArray()->first();
                $rows[] = [
                    'prant_id'   => $pid,
                    'prant_name' => $prantNames[$pid] ?? 'Unknown',
                    'amount'     => (float) ($sum['amount'] ?? 0),
                ];
            }
            usort($rows, static fn ($a, $b) => $b['amount'] <=> $a['amount']);

            $report[] = [
                'provider' => $g['provider'],
                'prants'   => $rows,
                'total'    => array_sum(array_column($rows, 'amount')),
            ];
        }

        return view('reports/shared_gateway_accounts', [
            'title'  => 'Shared Gateway Accounts',
            'asOf'   => $asOf,
            'report' => $report,
        ]);
    }

    /**
     * Every user who has ever collected a receipted enrolment, ranked
     * highest to lowest by their total headcount (heads + family
     * members, same convention as every other report in this app) —
     * "who's actually bringing in the numbers", across any combination
     * of Prant/Jila/Prakhand rather than one at a time. Super Admin/
     * Dev Admin only for now. Filtered by the enrolment's own location
     * (enrolments.prant_id/jila_id/prakhand_id), same as every other
     * location filter in this controller — not the collecting user's own
     * assigned location, so an Admin who enrols outside their usual area
     * still counts toward that area here.
     */
    public function userWiseCounts()
    {
        $actor = $this->currentUser();
        if (! $actor->hasGlobalAccess()) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $get = $this->request->getGet();

        return view('reports/user_counts', [
            'title'       => 'User-wise Enrolment Counts',
            'rows'        => $this->userWiseCountsRows(),
            'from'        => (string) ($get['from'] ?? ''),
            'to'          => (string) ($get['to'] ?? ''),
            'prants'      => (new PrantModel())->orderBy('name', 'ASC')->findAll(),
            'jilas'       => (new JilaModel())->orderBy('name', 'ASC')->findAll(),
            'prakhands'   => (new PrakhandModel())->orderBy('name', 'ASC')->findAll(),
            'selectedPrantIds'    => $this->selectedIdsFromGet('prant_id'),
            'selectedJilaIds'     => $this->selectedIdsFromGet('jila_id'),
            'selectedPrakhandIds' => $this->selectedIdsFromGet('prakhand_id'),
        ]);
    }

    /** @return list<int> */
    private function selectedIdsFromGet(string $key): array
    {
        return array_values(array_filter(array_map('intval', (array) ($this->request->getGet($key) ?? []))));
    }

    /**
     * Shared by userWiseCounts()/exportUserCountsCsv()/exportUserCountsExcel()/
     * exportUserCountsPdf() -- every one of these always agrees on the
     * same filtered, sorted rows, same principle as applyFilters()/
     * streamReportRows() above for the main report.
     *
     * @return list<array{user_id:int,name:string,phone:string,role:string,prant:string,jila:string,prakhand:string,count:int}>
     */
    private function userWiseCountsRows(): array
    {
        $get = $this->request->getGet();

        $query = (new EnrolmentModel())->whereIn('status', Enrolment::RECEIPTED_STATUSES);
        if (! empty($get['from'])) {
            $query->where('created_at >=', $get['from'] . ' 00:00:00');
        }
        if (! empty($get['to'])) {
            $query->where('created_at <=', $get['to'] . ' 23:59:59');
        }
        if ($prantIds = $this->selectedIdsFromGet('prant_id')) {
            $query->whereIn('prant_id', $prantIds);
        }
        if ($jilaIds = $this->selectedIdsFromGet('jila_id')) {
            $query->whereIn('jila_id', $jilaIds);
        }
        if ($prakhandIds = $this->selectedIdsFromGet('prakhand_id')) {
            $query->whereIn('prakhand_id', $prakhandIds);
        }

        // Heads + family members per collector, via a join -- never by
        // pulling every enrolment id into PHP first (see
        // managementDashboard()'s own comment on exactly this).
        $countRows = $query
            ->join('enrolment_family_members efm', 'efm.enrolment_id = enrolments.id', 'left')
            ->select('enrolments.collected_by_user_id, COUNT(DISTINCT enrolments.id) AS enrolment_count, COUNT(efm.id) AS family_count', false)
            ->where('enrolments.collected_by_user_id IS NOT NULL')
            ->groupBy('enrolments.collected_by_user_id')
            ->asArray()->findAll();

        if (! $countRows) {
            return [];
        }

        $usersById = [];
        foreach ((new UserModel())->whereIn('id', array_column($countRows, 'collected_by_user_id'))->findAll() as $u) {
            $usersById[$u->id] = $u;
        }
        $prantNames    = array_column((new PrantModel())->findAll(), 'name', 'id');
        $jilaNames     = array_column((new JilaModel())->findAll(), 'name', 'id');
        $prakhandNames = array_column((new PrakhandModel())->findAll(), 'name', 'id');

        $rows = [];
        foreach ($countRows as $row) {
            $uid  = (int) $row['collected_by_user_id'];
            $user = $usersById[$uid] ?? null;

            // A blank Jila/Prakhand on this user's own profile isn't
            // missing data for most roles above Prakhand Admin — it
            // means their own role administers EVERY Jila/Prakhand
            // within whatever they are scoped to (a Pranta/Kendreeya
            // Admin has no single Jila of their own; a Sub/Jila Admin has
            // no single Prakhand), so "All Jilas"/"All Prakhands" reads
            // true to what they actually cover, unlike a bare "—" (which
            // reads as "we don't know"). Super/Dev Admin, unscoped to any
            // location at all, get the same treatment one tier up too. A
            // genuinely missing value for a role that SHOULD always have
            // one (Prakhand Admin, Karyakarta) still shows "—" — that
            // really is a data gap, not "administers everything".
            [$prantLabel, $jilaLabel, $prakhandLabel] = match ($user->role ?? null) {
                User::ROLE_SUPER_ADMIN, User::ROLE_DEV_ADMIN => ['All Prants', 'All Jilas', 'All Prakhands'],
                User::ROLE_KENDREEYA_ADMIN, User::ROLE_PRANTA_ADMIN => [
                    $user->prant_id ? ($prantNames[$user->prant_id] ?? '—') : 'All Prants',
                    'All Jilas',
                    'All Prakhands',
                ],
                User::ROLE_SUB_ADMIN => [
                    $user->prant_id ? ($prantNames[$user->prant_id] ?? '—') : '—',
                    $user->jila_id ? ($jilaNames[$user->jila_id] ?? '—') : 'All Jilas',
                    'All Prakhands',
                ],
                default => [
                    $user && $user->prant_id ? ($prantNames[$user->prant_id] ?? '—') : '—',
                    $user && $user->jila_id ? ($jilaNames[$user->jila_id] ?? '—') : '—',
                    $user && $user->prakhand_id ? ($prakhandNames[$user->prakhand_id] ?? '—') : '—',
                ],
            };

            $rows[] = [
                'user_id'  => $uid,
                'name'     => $user->name ?? 'Unknown',
                'phone'    => $user->phone ?? '',
                'role'     => $user ? (User::ROLE_LABELS[$user->role] ?? $user->role) : '—',
                'prant'    => $prantLabel,
                'jila'     => $jilaLabel,
                'prakhand' => $prakhandLabel,
                'count'    => (int) $row['enrolment_count'] + (int) $row['family_count'],
            ];
        }

        usort($rows, static fn ($a, $b) => $b['count'] <=> $a['count']);

        return $rows;
    }

    public function exportUserCountsCsv()
    {
        $this->requireExportAccess();

        $rows = $this->userWiseCountsRows();

        $out = fopen('php://temp', 'w+');
        fputcsv($out, ['User', 'Phone', 'Role', 'Prant', 'Jila', 'Prakhand', 'Enrolment Count']);
        foreach ($rows as $r) {
            fputcsv($out, [$r['name'], $r['phone'], $r['role'], $r['prant'], $r['jila'], $r['prakhand'], $r['count']]);
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $this->response
            ->setHeader('Content-Type', 'text/csv')
            ->setHeader('Content-Disposition', 'attachment; filename="user-wise-enrolment-counts-' . date('Y-m-d') . '.csv"')
            ->setBody($csv);
    }

    public function exportUserCountsExcel()
    {
        $this->requireExportAccess();

        $rows = $this->userWiseCountsRows();

        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle('User-wise Counts');

        $headers = ['User', 'Phone', 'Role', 'Prant', 'Jila', 'Prakhand', 'Enrolment Count'];
        $sheet->fromArray($headers, null, 'A1');
        $sheet->getStyle('A1:G1')->getFont()->setBold(true);

        $rowNum = 2;
        foreach ($rows as $r) {
            $sheet->fromArray([$r['name'], $r['phone'], $r['role'], $r['prant'], $r['jila'], $r['prakhand'], $r['count']], null, 'A' . $rowNum);
            $rowNum++;
        }
        foreach (range('A', 'G') as $col) {
            $sheet->getColumnDimension($col)->setWidth(20);
        }

        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');
        $body = ob_get_clean();

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="user-wise-enrolment-counts-' . date('Y-m-d') . '.xlsx"')
            ->setBody($body);
    }

    public function exportUserCountsPdf()
    {
        $this->requireExportAccess();

        $rows = $this->userWiseCountsRows();

        $html = view('reports/user_counts_pdf', [
            'rows'        => $rows,
            'generatedAt' => date('d M Y, h:i A'),
        ]);

        $mpdf = new Mpdf([
            'mode'    => 'UTF-8',
            'format'  => 'A4-L',
            'tempDir' => WRITEPATH . 'fonts_cache',
        ]);
        $mpdf->WriteHTML($html);

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="user-wise-enrolment-counts-' . date('Y-m-d') . '.pdf"')
            ->setBody($mpdf->Output('', 'S'));
    }

    public function saveTemplate()
    {
        $actor = $this->currentUser();
        $name  = trim((string) $this->request->getPost('name'));
        if ($name === '') {
            return redirect()->back()->with('error', 'Give the report template a name.');
        }

        $post    = $this->request->getPost();
        $filters = array_filter(
            array_intersect_key($post, array_flip(self::FILTER_KEYS)),
            static fn ($v) => $v !== null && $v !== ''
        );
        $fields  = array_values(array_intersect(array_keys(self::FIELD_CATALOG), $post['fields'] ?? []));

        (new ReportTemplateModel())->insert([
            'user_id'      => $actor->id,
            'name'         => $name,
            'filters_json' => json_encode($filters),
            'fields_json'  => json_encode($fields ?: self::DEFAULT_FIELDS),
        ]);

        return redirect()->to('/admin/reports')->with('success', "Saved report template \"{$name}\".");
    }

    public function deleteTemplate($id)
    {
        $id = (int) $id;

        $actor = $this->currentUser();
        $tpl   = (new ReportTemplateModel())->find($id);
        if ($tpl && (int) $tpl['user_id'] === $actor->id) {
            (new ReportTemplateModel())->delete($id);

            return redirect()->to('/admin/reports')->with('success', 'Report template removed.');
        }

        return redirect()->to('/admin/reports')->with('error', 'Template not found.');
    }

    /** Export is restricted to Super Admin/Dev Admin, plus Kendreeya Admin — see canExport()/the $actor->... check below for the same rule used wherever a view needs to know this without throwing. Hiding the buttons there isn't enough on its own, since these URLs are otherwise reachable directly. */
    private function requireExportAccess(): void
    {
        $actor = $this->currentUser();
        if (! $actor->hasGlobalAccess() && $actor->role !== User::ROLE_KENDREEYA_ADMIN) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
    }

    public function exportCsv()
    {
        $this->requireExportAccess();

        $fields = $this->selectedFields();

        $out = fopen('php://temp', 'w+');
        fputcsv($out, array_map(fn ($f) => self::FIELD_CATALOG[$f], $fields));
        $this->streamReportRows($this->currentUser(), static function ($r) use ($out, $fields) {
            fputcsv($out, array_map(static fn ($f) => report_field_value($r, $f), $fields));
        });
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $this->response
            ->setHeader('Content-Type', 'text/csv')
            ->setHeader('Content-Disposition', 'attachment; filename="report-' . date('Y-m-d') . '.csv"')
            ->setBody($csv);
    }

    public function exportExcel()
    {
        $this->requireExportAccess();

        // PhpSpreadsheet's own per-cell overhead scales with row count
        // regardless of how rows are fetched — streaming the DB side
        // (below) avoids ALSO holding a full duplicate PHP array of rows
        // in memory, but this export can still legitimately need more
        // than the default 128M once a filtered set runs into the tens
        // of thousands of people. Scoped to this request only.
        ini_set('memory_limit', '512M');

        $fields = $this->selectedFields();

        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Report');

        $headers = array_map(fn ($f) => self::FIELD_CATALOG[$f], $fields);
        $sheet->fromArray($headers, null, 'A1');
        $sheet->getStyle('A1:' . $sheet->getHighestColumn() . '1')->getFont()->setBold(true);

        $rowNum = 2;
        $this->streamReportRows($this->currentUser(), function ($r) use ($sheet, $fields, &$rowNum) {
            $sheet->fromArray(array_map(static fn ($f) => report_field_value($r, $f), $fields), null, 'A' . $rowNum);
            $rowNum++;
        });
        foreach (range('A', $sheet->getHighestColumn()) as $col) {
            $sheet->getColumnDimension($col)->setWidth(20);
        }

        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');
        $body = ob_get_clean();

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="report-' . date('Y-m-d') . '.xlsx"')
            ->setBody($body);
    }

    public function exportPdf()
    {
        $this->requireExportAccess();

        $actor = $this->currentUser();

        $enrolmentCount = $this->applyFilters((new EnrolmentModel())->scopedTo($actor)->joinDetails())
            ->countAllResults();

        if ($enrolmentCount > self::PDF_EXPORT_LIMIT) {
            return redirect()->back()->with('error',
                'This filtered report has ' . number_format($enrolmentCount) . ' enrolments — too many for a PDF. Narrow the filters first, or use CSV/Excel export instead, which handle any size.');
        }

        // Mpdf needs the whole HTML string up front, so unlike the CSV/
        // Excel exports this one can't avoid holding every row (and the
        // HTML built from them) in memory at once — streaming the DB
        // fetch still avoids doubling that via a second buffered result
        // set, but very large filtered sets are still heavier here than
        // as CSV/Excel. Prefer those two for a full, unfiltered export.
        ini_set('memory_limit', '512M');

        $fields = $this->selectedFields();
        $rows   = $this->collectReportRows($this->currentUser());

        $html = view('reports/pdf', [
            'fieldCatalog' => self::FIELD_CATALOG,
            'fields'       => $fields,
            'rows'         => $rows,
            'generatedAt'  => date('d M Y, h:i A'),
            'fieldValue'   => static fn ($row, $field) => report_field_value($row, $field),
        ]);

        $mpdf = new Mpdf([
            'mode'    => 'UTF-8',
            'format'  => 'A4-L',
            'tempDir' => WRITEPATH . 'fonts_cache',
        ]);
        $mpdf->WriteHTML($html);

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="report-' . date('Y-m-d') . '.pdf"')
            ->setBody($mpdf->Output('', 'S'));
    }
}
