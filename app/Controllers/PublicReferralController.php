<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Entities\User;
use App\Libraries\Enrolment\EnrolmentService;
use App\Models\AuditLogModel;
use App\Models\EnrolmentModel;
use App\Models\ProgrammeModel;
use App\Models\ProgrammeReferralTokenModel;
use App\Models\UserModel;

/**
 * Public, unauthenticated Hithachintak self-registration through a
 * Karyakarta's/Admin's own personal referral link ("/r/<token>"). The
 * link owner never logs the registrant in or acts on their behalf
 * beyond being credited as collected_by_user_id — same meaning as any
 * other enrolment they're credited with (see EnrolmentModel::
 * scopedTo()) — so it counts toward their existing totals everywhere
 * automatically. The registrant fills in their own details here and
 * pays online on their own device, through the exact same engine
 * (EnrolmentService::start()) every other enrolment path in this app
 * uses — this is a new front door, not a parallel implementation.
 *
 * Deliberately narrower than the admin "New Enrolment" form it mirrors
 * (see EnrolmentController::newForm()/prepareEnrolmentData()):
 * Hithachintak only, online payment only (no OTP needed either — an
 * online payment is verified by the gateway/the donor's own device,
 * same as the admin-entered online path), and no location picker at
 * all — silently filed under the link owner's own Prant/Jila/Prakhand.
 */
class PublicReferralController extends BaseController
{
    public function __construct()
    {
        helper('app');
    }

    private function service(): EnrolmentService
    {
        return new EnrolmentService();
    }

    /** Resolves the link token to its owner, or null if it's invalid/unknown. */
    private function resolveOwner(string $token): ?User
    {
        return (new UserModel())->findByReferralToken($token);
    }

    /**
     * What location picker (if any) the public form needs for this link
     * owner. Only Karyakarta and Prakhand Admin ever administer at the
     * finest tier (one exact Prakhand) — for either, "locked to one"
     * genuinely means no picker is needed at all, same silent auto-fill
     * as any other link. Pranta/Kendreeya Admin (Prant tier) and Sub
     * Admin (Jila tier) are never at the finest tier even when locked to
     * a single Prant/Jila — that one Prant/Jila still spans many finer
     * locations they administer, and the registrant could be from any of
     * them, so they always get a picker for whatever's below their own
     * tier, scoped to just their own assigned locations — a small,
     * finite, pre-rendered list (never the full location tree), so the
     * public form never needs a login-gated location lookup endpoint.
     * store() re-validates the submitted choice against this exact same
     * list — never trusts a client-submitted id as-is.
     *
     * 'top' is the options list for whichever tier is the entry point —
     * the owner's own restricted set for 'prant'/'jila'/'prakhand' types,
     * every Prant for 'cascade'. Any tier BELOW that entry point can be
     * narrowed further (Jila/Prakhand under a chosen Prant; Prakhand
     * under a chosen Jila) — the owner already administers everything
     * under their own resolved entry-point choice, so no narrower
     * permitted set applies there; 'jilas'/'prakhands' carry the full
     * (unrestricted) lists needed to cascade into that narrowing, filtered
     * client-side (no login-gated lookup endpoint for the public form to
     * call). store() re-derives/re-validates every id itself — never
     * trusts a client-submitted one as-is.
     *
     * 'prantName'/'jilaName'/'prakhandName' are the resolved display names
     * for whichever tiers are ALREADY locked/known at render time (not
     * left to a live, user-visible select) — e.g. the fixed Prant of a
     * single-Prant Pranta Admin, or all three for 'none'. A tier the
     * registrant actively picks via a visible <select> needs no such
     * name here — the select's own chosen option already shows it. Where
     * a parent tier only becomes known once the registrant picks a
     * narrower one it owns (e.g. a multi-Jila Sub Admin's Prant, only
     * knowable once they pick which Jila) its *Name here stays null and
     * 'prantNameMap'/'jilaNameMap' instead carry an id => name lookup
     * (scoped to just the ids actually reachable from 'top') for the
     * view's JS to resolve once that choice is made — never the full
     * location tree.
     *
     * @return array{type: 'none'|'prant'|'jila'|'prakhand'|'cascade', top: list<array>, jilas: list<array>, prakhands: list<array>, prant_id: ?int, jila_id: ?int, prakhand_id: ?int, prantName: ?string, jilaName: ?string, prakhandName: ?string, prantNameMap: array<int,string>, jilaNameMap: array<int,string>}
     */
    private function buildLocationPicker(User $owner): array
    {
        $jilaModel     = new \App\Models\JilaModel();
        $prakhandModel = new \App\Models\PrakhandModel();
        $prantModel    = new \App\Models\PrantModel();

        $nameMap = static function (array $rows): array {
            return array_combine(array_column($rows, 'id'), array_column($rows, 'name'));
        };

        if ($owner->role === User::ROLE_KARYAKARTA) {
            $prant    = $prantModel->find($owner->prant_id);
            $jila     = $jilaModel->find($owner->jila_id);
            $prakhand = $prakhandModel->find($owner->prakhand_id);

            return [
                'type' => 'none', 'top' => [], 'jilas' => [], 'prakhands' => [],
                'prant_id' => $owner->prant_id, 'jila_id' => $owner->jila_id, 'prakhand_id' => $owner->prakhand_id,
                'prantName' => $prant['name'] ?? null, 'jilaName' => $jila['name'] ?? null, 'prakhandName' => $prakhand['name'] ?? null,
                'prantNameMap' => [], 'jilaNameMap' => [],
            ];
        }

        if ($owner->hasGlobalAccess()) {
            // Unassigned to any single location, unlike every other role
            // here — the only case whose entry point is the full Prant
            // list rather than an owner-restricted slice.
            $prants    = $prantModel->orderBy('name', 'ASC')->findAll();
            $jilas     = $jilaModel->orderBy('name', 'ASC')->findAll();
            $prakhands = $prakhandModel->orderBy('name', 'ASC')->findAll();

            return [
                'type'      => 'cascade',
                'top'       => array_map(static fn ($p) => ['id' => $p['id'], 'name' => $p['name']], $prants),
                'jilas'     => array_map(static fn ($j) => ['id' => $j['id'], 'name' => $j['name'], 'prant_id' => $j['prant_id']], $jilas),
                'prakhands' => array_map(static fn ($pk) => ['id' => $pk['id'], 'name' => $pk['name'], 'jila_id' => $pk['jila_id']], $prakhands),
                'prant_id'  => null, 'jila_id' => null, 'prakhand_id' => null,
                'prantName' => null, 'jilaName' => null, 'prakhandName' => null,
                'prantNameMap' => [], 'jilaNameMap' => [],
            ];
        }

        if (in_array($owner->role, [User::ROLE_PRANTA_ADMIN, User::ROLE_KENDREEYA_ADMIN], true)) {
            $ids = \App\Libraries\Rbac\LocationScope::prantIds($owner);
            if (is_array($ids) && count($ids) === 1) {
                // Locked to one Prant, but a Prant is never the finest
                // tier — it still spans many Jilas/Prakhands the owner
                // administers, and the registrant could be from any of
                // them. Same picker shape as the multi-Jila Sub Admin
                // case below ('jila' type), just scoped to the Jilas
                // under this one fixed Prant instead of an arbitrary
                // assigned set — the view/JS don't care which.
                $prant     = $prantModel->find($ids[0]);
                $jilas     = $jilaModel->where('prant_id', $ids[0])->orderBy('name', 'ASC')->findAll();
                $jilaIds   = array_column($jilas, 'id');
                $prakhands = $jilaIds === [] ? [] : $prakhandModel->whereIn('jila_id', $jilaIds)->orderBy('name', 'ASC')->findAll();

                return [
                    'type'      => 'jila',
                    'top'       => array_map(static fn ($j) => ['id' => $j['id'], 'name' => $j['name'], 'prant_id' => $j['prant_id']], $jilas),
                    'jilas'     => [],
                    'prakhands' => array_map(static fn ($pk) => ['id' => $pk['id'], 'name' => $pk['name'], 'jila_id' => $pk['jila_id']], $prakhands),
                    'prant_id'  => null, 'jila_id' => null, 'prakhand_id' => null,
                    'prantName' => $prant['name'] ?? null, 'jilaName' => null, 'prakhandName' => null,
                    'prantNameMap' => [], 'jilaNameMap' => [],
                ];
            }
            $prants    = $ids === null ? $prantModel->orderBy('name', 'ASC')->findAll() : $prantModel->whereIn('id', $ids)->orderBy('name', 'ASC')->findAll();
            $jilas     = $jilaModel->orderBy('name', 'ASC')->findAll();
            $prakhands = $prakhandModel->orderBy('name', 'ASC')->findAll();

            return [
                'type'      => 'prant',
                'top'       => array_map(static fn ($p) => ['id' => $p['id'], 'name' => $p['name']], $prants),
                'jilas'     => array_map(static fn ($j) => ['id' => $j['id'], 'name' => $j['name'], 'prant_id' => $j['prant_id']], $jilas),
                'prakhands' => array_map(static fn ($pk) => ['id' => $pk['id'], 'name' => $pk['name'], 'jila_id' => $pk['jila_id']], $prakhands),
                'prant_id'  => null, 'jila_id' => null, 'prakhand_id' => null,
                'prantName' => null, 'jilaName' => null, 'prakhandName' => null,
                'prantNameMap' => [], 'jilaNameMap' => [],
            ];
        }

        if ($owner->role === User::ROLE_SUB_ADMIN) {
            $ids = \App\Libraries\Rbac\LocationScope::jilaIds($owner);
            if (is_array($ids) && count($ids) === 1) {
                // Locked to one Jila, but that Jila still spans many
                // Prakhands the owner administers — same picker shape as
                // the multi-Prakhand Prakhand Admin case below
                // ('prakhand' type), just scoped to the Prakhands under
                // this one fixed Jila.
                $jila      = $jilaModel->find($ids[0]);
                $prant     = $jila ? $prantModel->find($jila['prant_id']) : null;
                $prakhands = $prakhandModel->where('jila_id', $ids[0])->orderBy('name', 'ASC')->findAll();
                $top       = [];
                foreach ($prakhands as $pk) {
                    $top[] = ['id' => $pk['id'], 'name' => $pk['name'], 'jila_id' => $pk['jila_id'], 'prant_id' => $jila['prant_id'] ?? null];
                }

                return [
                    'type' => 'prakhand', 'top' => $top, 'jilas' => [], 'prakhands' => [],
                    'prant_id' => null, 'jila_id' => null, 'prakhand_id' => null,
                    'prantName' => $prant['name'] ?? null, 'jilaName' => $jila['name'] ?? null, 'prakhandName' => null,
                    'prantNameMap' => [], 'jilaNameMap' => [],
                ];
            }
            $jilas     = $ids === null ? $jilaModel->orderBy('name', 'ASC')->findAll() : $jilaModel->whereIn('id', $ids)->orderBy('name', 'ASC')->findAll();
            $prakhands = $prakhandModel->orderBy('name', 'ASC')->findAll();

            // Prant isn't known until a Jila is picked (the owner's
            // assigned Jilas can span more than one Prant) — scope the
            // lookup map to just the Prants actually referenced above,
            // never the full table.
            $prantIds    = array_values(array_unique(array_column($jilas, 'prant_id')));
            $prantNameMap = $prantIds === [] ? [] : $nameMap($prantModel->whereIn('id', $prantIds)->findAll());

            return [
                'type'      => 'jila',
                'top'       => array_map(static fn ($j) => ['id' => $j['id'], 'name' => $j['name'], 'prant_id' => $j['prant_id']], $jilas),
                'jilas'     => [],
                'prakhands' => array_map(static fn ($pk) => ['id' => $pk['id'], 'name' => $pk['name'], 'jila_id' => $pk['jila_id']], $prakhands),
                'prant_id'  => null, 'jila_id' => null, 'prakhand_id' => null,
                'prantName' => null, 'jilaName' => null, 'prakhandName' => null,
                'prantNameMap' => $prantNameMap, 'jilaNameMap' => [],
            ];
        }

        if ($owner->role === User::ROLE_PRAKHAND_ADMIN) {
            $ids = \App\Libraries\Rbac\LocationScope::prakhandIds($owner);
            if (is_array($ids) && count($ids) === 1) {
                $prakhand = $prakhandModel->find($ids[0]);
                $jila     = $prakhand ? $jilaModel->find($prakhand['jila_id']) : null;
                $prant    = $jila ? $prantModel->find($jila['prant_id']) : null;

                return [
                    'type' => 'none', 'top' => [], 'jilas' => [], 'prakhands' => [],
                    'prant_id' => $jila['prant_id'] ?? null, 'jila_id' => $prakhand['jila_id'] ?? null, 'prakhand_id' => $ids[0],
                    'prantName' => $prant['name'] ?? null, 'jilaName' => $jila['name'] ?? null, 'prakhandName' => $prakhand['name'] ?? null,
                    'prantNameMap' => [], 'jilaNameMap' => [],
                ];
            }
            $prakhands = $ids === null ? $prakhandModel->orderBy('name', 'ASC')->findAll() : $prakhandModel->whereIn('id', $ids)->orderBy('name', 'ASC')->findAll();
            $top       = [];
            foreach ($prakhands as $pk) {
                $jila  = $jilaModel->find($pk['jila_id']);
                $top[] = ['id' => $pk['id'], 'name' => $pk['name'], 'jila_id' => $pk['jila_id'], 'prant_id' => $jila['prant_id'] ?? null];
            }

            // Neither Jila nor Prant is known until a Prakhand is picked
            // (the owner's assigned Prakhands can span more than one
            // Jila/Prant) — scope both lookup maps to just the ids
            // actually referenced above, never the full tables.
            $jilaIds      = array_values(array_unique(array_column($top, 'jila_id')));
            $prantIds     = array_values(array_unique(array_column($top, 'prant_id')));
            $jilaNameMap  = $jilaIds === [] ? [] : $nameMap($jilaModel->whereIn('id', $jilaIds)->findAll());
            $prantNameMap = $prantIds === [] ? [] : $nameMap($prantModel->whereIn('id', $prantIds)->findAll());

            // Prakhand is the finest tier — nothing left to narrow below it.
            return [
                'type' => 'prakhand', 'top' => $top, 'jilas' => [], 'prakhands' => [],
                'prant_id' => null, 'jila_id' => null, 'prakhand_id' => null,
                'prantName' => null, 'jilaName' => null, 'prakhandName' => null,
                'prantNameMap' => $prantNameMap, 'jilaNameMap' => $jilaNameMap,
            ];
        }

        $prant = $prantModel->find($owner->prant_id);
        $jila  = $jilaModel->find($owner->jila_id);
        $prakhand = $prakhandModel->find($owner->prakhand_id);

        return [
            'type' => 'none', 'top' => [], 'jilas' => [], 'prakhands' => [],
            'prant_id' => $owner->prant_id, 'jila_id' => $owner->jila_id, 'prakhand_id' => $owner->prakhand_id,
            'prantName' => $prant['name'] ?? null, 'jilaName' => $jila['name'] ?? null, 'prakhandName' => $prakhand['name'] ?? null,
            'prantNameMap' => [], 'jilaNameMap' => [],
        ];
    }

    public function showForm($token)
    {
        $owner = $this->resolveOwner((string) $token);
        if (! $owner) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $programme = (new ProgrammeModel())->byCode('hc');

        $picker     = $this->buildLocationPicker($owner);
        $brokenLink = ($picker['type'] === 'none' && ! $picker['prant_id']) || ($picker['type'] !== 'none' && $picker['top'] === []);

        return view('referral/form', [
            'title'            => 'Register as Hithachintak',
            'token'            => $token,
            'owner'            => $owner,
            'programme'        => $programme,
            'locationPicker'   => $picker,
            'brokenLink'       => $brokenLink,
            // Registration is closed, not broken, once the programme
            // itself is switched off in Masters → Programmes — same
            // check store() repeats server-side, never trusting that
            // this is the path a submission actually came through.
            'programmeClosed' => ! $programme || ($programme['status'] ?? '') !== 'active',
            'professions'      => \App\Controllers\EnrolmentController::PROFESSIONS,
        ]);
    }

    public function store($token)
    {
        $token = (string) $token;
        $owner = $this->resolveOwner($token);
        if (! $owner) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $programme = (new ProgrammeModel())->byCode('hc');
        if (! $programme || ($programme['status'] ?? '') !== 'active') {
            return redirect()->to(site_url('r/' . $token))
                ->with('error', 'Hithachintak registration is currently closed. Please check back later.');
        }

        $picker = $this->buildLocationPicker($owner);

        $post = $this->request->getPost();

        // Resolve prant_id/jila_id/prakhand_id ourselves — never trust a
        // client-submitted id as-is. The entry-point tier (Prant for
        // 'prant'/'cascade', Jila for 'jila', Prakhand for 'prakhand')
        // must come from the owner's own permitted set ($picker['top']);
        // anything narrowed further below that (a Jila under the chosen
        // Prant, a Prakhand under the chosen Jila) only needs to be real
        // and internally consistent, since the owner already administers
        // everything under their own resolved entry-point choice.
        if ($picker['type'] === 'none') {
            $prantId    = $picker['prant_id'];
            $jilaId     = $picker['jila_id'];
            $prakhandId = $picker['prakhand_id'];
        } else {
            $prantId    = (int) ($post['prant_id'] ?? 0) ?: null;
            $jilaId     = (int) ($post['jila_id'] ?? 0) ?: null;
            $prakhandId = (int) ($post['prakhand_id'] ?? 0) ?: null;

            if ($picker['type'] === 'cascade') {
                if (! $prantId || ! (new \App\Models\PrantModel())->find($prantId)) {
                    return redirect()->to(site_url('r/' . $token))->withInput()->with('error', 'Select a valid Prant.');
                }
            } elseif ($picker['type'] === 'prant') {
                $validIds = array_column($picker['top'], 'id');
                if (! $prantId || ! in_array($prantId, $validIds, true)) {
                    return redirect()->to(site_url('r/' . $token))->withInput()->with('error', 'Select a valid Prant.');
                }
            } elseif ($picker['type'] === 'jila') {
                $match = null;
                foreach ($picker['top'] as $opt) {
                    if ((int) $opt['id'] === $jilaId) {
                        $match = $opt;
                        break;
                    }
                }
                if (! $match) {
                    return redirect()->to(site_url('r/' . $token))->withInput()->with('error', 'Select a valid Jila.');
                }
                $prantId = $match['prant_id'];
            } elseif ($picker['type'] === 'prakhand') {
                $match = null;
                foreach ($picker['top'] as $opt) {
                    if ((int) $opt['id'] === $prakhandId) {
                        $match = $opt;
                        break;
                    }
                }
                if (! $match) {
                    return redirect()->to(site_url('r/' . $token))->withInput()->with('error', 'Select a valid Prakhand.');
                }
                $jilaId  = $match['jila_id'];
                $prantId = $match['prant_id'];
            }

            // Jila and Prakhand are mandatory wherever they're shown as a
            // choice at all — only 'none' (the owner's single assigned
            // location, no form input needed) and 'prakhand' (already
            // fully resolved from its own required top select) skip
            // these checks.
            if (in_array($picker['type'], ['cascade', 'prant'], true)) {
                if (! $jilaId) {
                    return redirect()->to(site_url('r/' . $token))->withInput()->with('error', 'Select a Jila.');
                }
                $jila = (new \App\Models\JilaModel())->find($jilaId);
                if (! $jila || (int) $jila['prant_id'] !== $prantId) {
                    return redirect()->to(site_url('r/' . $token))->withInput()->with('error', 'Select a valid Jila for the chosen Prant.');
                }
            }
            if (in_array($picker['type'], ['cascade', 'prant', 'jila'], true)) {
                if (! $prakhandId) {
                    return redirect()->to(site_url('r/' . $token))->withInput()->with('error', 'Select a Prakhand.');
                }
                $prakhand = (new \App\Models\PrakhandModel())->find($prakhandId);
                if (! $prakhand || (int) $prakhand['jila_id'] !== $jilaId) {
                    return redirect()->to(site_url('r/' . $token))->withInput()->with('error', 'Select a valid Prakhand for the chosen Jila.');
                }
            }
        }

        if (! $prantId) {
            return redirect()->to(site_url('r/' . $token))
                ->with('error', "This registration link isn't set up correctly — please contact whoever shared it with you.");
        }

        $rules = [
            'member_first_name' => 'required|min_length[2]|max_length[100]',
            'member_phone'      => 'required|regex_match[/^[6-9][0-9]{9}$/]',
            'age_or_dob'        => 'required|max_length[30]',
            'address'           => 'required|max_length[255]',
            'email'             => 'permit_empty|valid_email',
            'gender'            => 'required',
        ];

        if (! $this->validateData($post, $rules)) {
            return redirect()->to(site_url('r/' . $token))->withInput()->with('errors', $this->validator->getErrors());
        }

        if (! \App\Libraries\Enrolment\AgeParser::meetsMinimumAge($post['age_or_dob'])) {
            return redirect()->to(site_url('r/' . $token))->withInput()
                ->with('error', 'Must be at least ' . \App\Libraries\Enrolment\AgeParser::MIN_AGE . ' years old — enter a valid age or date of birth.');
        }

        $phoneDigits = preg_replace('/\D/', '', (string) $post['member_phone']);

        $enrolmentModel = new EnrolmentModel();
        if ($enrolmentModel->hasActiveHithachintak($phoneDigits)) {
            return redirect()->to(site_url('r/' . $token))->withInput()
                ->with('error', 'This mobile number is already registered for Hithachintak.');
        }
        $enrolmentModel->cancelStaleAwaitingHithachintak($phoneDigits, $owner->id);

        $familyFirstNames  = $post['family_first_name'] ?? [];
        $familyAges        = $post['family_age'] ?? [];
        $familyProfessions = $post['family_profession'] ?? [];
        $familyContacts    = $post['family_contact'] ?? [];
        $familyGenders     = $post['family_gender'] ?? [];
        $familyMembers     = [];
        foreach ($familyFirstNames as $i => $firstName) {
            if (trim((string) $firstName) === '') {
                continue;
            }
            if (! \App\Libraries\Enrolment\AgeParser::meetsMinimumAge($familyAges[$i] ?? null)) {
                return redirect()->to(site_url('r/' . $token))->withInput()
                    ->with('error', 'Family member ' . ($i + 1) . ': must be at least ' . \App\Libraries\Enrolment\AgeParser::MIN_AGE . ' years old — enter a valid age or date of birth.');
            }
            $familyMembers[] = [
                'first_name'     => trim((string) $firstName),
                'last_name'      => '',
                'age_or_dob'     => $familyAges[$i] ?? null,
                'profession'     => $familyProfessions[$i] ?? null,
                'contact_number' => $familyContacts[$i] ?? null,
                'gender'         => $familyGenders[$i] ?? null,
            ];
        }

        $data = [
            'programme_code'    => 'hc',
            'prant_id'          => $prantId,
            'jila_id'           => $jilaId,
            'prakhand_id'       => $prakhandId,
            'language'          => 'en',
            'payment_mode'      => 'online',
            'member_first_name' => trim((string) $post['member_first_name']),
            'member_last_name'  => '',
            'member_phone'      => $phoneDigits,
            'age_or_dob'        => $post['age_or_dob'],
            'gender'            => $post['gender'],
            'profession'        => $post['profession'] ?? null,
            'address'           => $post['address'],
            'pincode'           => $post['pincode'] ?? null,
            'email'             => $post['email'] ?? null,
            'family_members'    => $familyMembers,
        ];

        try {
            $enrolment = $this->service()->start($data, $owner);
        } catch (\InvalidArgumentException $e) {
            return redirect()->to(site_url('r/' . $token))->withInput()->with('error', $e->getMessage());
        }

        // Ties the payment-launch step below to this same browser session
        // (and this same link) rather than a bare, guessable enrolment id
        // — nothing else gates /r/<token>/payment/<id> as public routes.
        session()->set('public_enrol_' . $enrolment->id, $token);

        (new AuditLogModel())->record($owner->id, 'hc_self_registered', 'enrolment', $enrolment->id, ['via_referral_token' => $token]);

        return redirect()->to(site_url('r/' . $token . '/payment/' . $enrolment->id) . '?auto=1');
    }

    /** Confirms this request's session is the one that created this enrolment via this exact link, and that the enrolment really does belong to this link's owner. */
    private function authorizePublicEnrolment(string $token, int $id): ?object
    {
        $owner = $this->resolveOwner($token);
        if (! $owner || session()->get('public_enrol_' . $id) !== $token) {
            return null;
        }

        $enrolment = (new EnrolmentModel())->find($id);
        if (! $enrolment || (int) $enrolment->collected_by_user_id !== $owner->id) {
            return null;
        }

        return (object) ['owner' => $owner, 'enrolment' => $enrolment];
    }

    public function showPayment($token, $id)
    {
        $token = (string) $token;
        $id    = (int) $id;

        $ctx = $this->authorizePublicEnrolment($token, $id);
        if (! $ctx) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $enrolment = $ctx->enrolment;

        if ($enrolment->hasReceipt()) {
            return redirect()->to(base_url('h/rid=' . $enrolment->public_token));
        }

        $availableGateways = $this->service()->availableGatewaysForPrant($enrolment->prant_id);

        return view('referral/payment', [
            'title'             => 'Complete your payment',
            'token'             => $token,
            'enrolment'         => $enrolment,
            'gatewayReady'      => $availableGateways !== [],
            'availableGateways' => $availableGateways,
            'autoPay'           => (bool) $this->request->getGet('auto') && count($availableGateways) === 1,
            // 'r/' here, always — this is the legacy, permanently-
            // Hithachintak route; showProgrammePayment() passes 'rp' for
            // the generic per-programme one (see storeProgramme()).
            'linkPrefix'        => 'r',
        ]);
    }

    /** Mirrors EnrolmentController::resolveGatewayChoice(). */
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

    public function payUpi($token, $id)
    {
        $token = (string) $token;
        $id    = (int) $id;

        $ctx = $this->authorizePublicEnrolment($token, $id);
        if (! $ctx) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $enrolment = $ctx->enrolment;

        $gateway = $this->resolveGatewayChoice($enrolment->prant_id, $this->request->getPost('gateway'));
        if (! $gateway) {
            return redirect()->to(site_url('r/' . $token . '/payment/' . $id))
                ->with('error', "Online payment isn't available right now — please try again shortly.");
        }

        $order = $this->service()->createOnlineOrder(
            $enrolment,
            $gateway,
            site_url("r/{$token}/payment/{$id}/pay/return"),
            base_url("webhooks/{$gateway}/{$enrolment->prant_id}")
        );
        if (! $order) {
            return redirect()->to(site_url('r/' . $token . '/payment/' . $id))
                ->with('error', "Online payment isn't available right now — please try again shortly.");
        }

        return view('referral/checkout', [
            'title'               => 'Redirecting you to payment',
            'token'               => $token,
            'enrolment'           => $enrolment,
            'order'               => $order,
            'returnUrl'           => site_url("r/{$token}/payment/{$id}/pay/return"),
            'cashfreeEnv'         => ENVIRONMENT === 'production' ? 'production' : 'sandbox',
            'inAppBrowser'        => detect_inapp_browser($this->request->getUserAgent()->getAgentString()),
            'checkoutDescription' => 'Hithachintak Abhiyan',
        ]);
    }

    public function payReturn($token, $id)
    {
        $token = (string) $token;
        $id    = (int) $id;

        $owner = $this->resolveOwner($token);
        if (! $owner) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $enrolment = (new EnrolmentModel())->find($id);
        if (! $enrolment || (int) $enrolment->collected_by_user_id !== $owner->id) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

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

        return redirect()->to(site_url('r/' . $token . '/payment/' . $id));
    }

    // ====================================================================
    // Generic, per-programme self-registration (/rp/<token>) — everything
    // below mirrors showForm()/store()/showPayment()/payUpi()/payReturn()
    // above, but for ANY one-time-payment programme (not just Hithachintak)
    // and driven by that programme's own configurable rules (min_age,
    // supports_family_members, pan_threshold — see Masters → Programmes)
    // instead of hardcoded 'hc' assumptions. Deliberately NOT merged into
    // the methods above: those are live, revenue-critical, and already
    // proven under real campaign traffic — this is new, additive, and
    // changes none of their behavior. Autopay/recurring programmes are
    // out of scope here (a materially different, subscription-based
    // payment flow); this only ever serves a non-recurring programme.
    // ====================================================================

    /** Resolves a per-programme referral token to its owning user AND target programme — null if unknown, or if either side no longer exists. */
    private function resolveProgrammeOwner(string $token): ?array
    {
        $row = (new ProgrammeReferralTokenModel())->findByToken($token);
        if (! $row) {
            return null;
        }

        $owner     = (new UserModel())->find($row['user_id']);
        $programme = (new ProgrammeModel())->find($row['programme_id']);
        if (! $owner || ! $programme) {
            return null;
        }

        return ['owner' => $owner, 'programme' => $programme];
    }

    public function showProgrammeForm($token)
    {
        $token = (string) $token;
        $ctx   = $this->resolveProgrammeOwner($token);
        if (! $ctx) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $owner     = $ctx['owner'];
        $programme = $ctx['programme'];

        $picker     = $this->buildLocationPicker($owner);
        $brokenLink = ($picker['type'] === 'none' && ! $picker['prant_id']) || ($picker['type'] !== 'none' && $picker['top'] === []);

        return view('referral/programme_form', [
            'title'           => 'Register for ' . $programme['name'],
            'token'           => $token,
            'owner'           => $owner,
            'programme'       => $programme,
            'locationPicker'  => $picker,
            'brokenLink'      => $brokenLink,
            'programmeClosed' => ($programme['status'] ?? '') !== 'active',
            'professions'     => \App\Controllers\EnrolmentController::PROFESSIONS,
        ]);
    }

    public function storeProgramme($token)
    {
        $token = (string) $token;
        $ctx   = $this->resolveProgrammeOwner($token);
        if (! $ctx) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $owner     = $ctx['owner'];
        $programme = $ctx['programme'];

        if (($programme['status'] ?? '') !== 'active') {
            return redirect()->to(site_url('rp/' . $token))
                ->with('error', $programme['name'] . ' registration is currently closed. Please check back later.');
        }

        $picker = $this->buildLocationPicker($owner);
        $post   = $this->request->getPost();

        // Identical location resolution to store() above — see its own
        // comments — just redirecting back to 'rp/' instead of 'r/'.
        if ($picker['type'] === 'none') {
            $prantId    = $picker['prant_id'];
            $jilaId     = $picker['jila_id'];
            $prakhandId = $picker['prakhand_id'];
        } else {
            $prantId    = (int) ($post['prant_id'] ?? 0) ?: null;
            $jilaId     = (int) ($post['jila_id'] ?? 0) ?: null;
            $prakhandId = (int) ($post['prakhand_id'] ?? 0) ?: null;

            if ($picker['type'] === 'cascade') {
                if (! $prantId || ! (new \App\Models\PrantModel())->find($prantId)) {
                    return redirect()->to(site_url('rp/' . $token))->withInput()->with('error', 'Select a valid Prant.');
                }
            } elseif ($picker['type'] === 'prant') {
                $validIds = array_column($picker['top'], 'id');
                if (! $prantId || ! in_array($prantId, $validIds, true)) {
                    return redirect()->to(site_url('rp/' . $token))->withInput()->with('error', 'Select a valid Prant.');
                }
            } elseif ($picker['type'] === 'jila') {
                $match = null;
                foreach ($picker['top'] as $opt) {
                    if ((int) $opt['id'] === $jilaId) {
                        $match = $opt;
                        break;
                    }
                }
                if (! $match) {
                    return redirect()->to(site_url('rp/' . $token))->withInput()->with('error', 'Select a valid Jila.');
                }
                $prantId = $match['prant_id'];
            } elseif ($picker['type'] === 'prakhand') {
                $match = null;
                foreach ($picker['top'] as $opt) {
                    if ((int) $opt['id'] === $prakhandId) {
                        $match = $opt;
                        break;
                    }
                }
                if (! $match) {
                    return redirect()->to(site_url('rp/' . $token))->withInput()->with('error', 'Select a valid Prakhand.');
                }
                $jilaId  = $match['jila_id'];
                $prantId = $match['prant_id'];
            }

            if (in_array($picker['type'], ['cascade', 'prant'], true)) {
                if (! $jilaId) {
                    return redirect()->to(site_url('rp/' . $token))->withInput()->with('error', 'Select a Jila.');
                }
                $jila = (new \App\Models\JilaModel())->find($jilaId);
                if (! $jila || (int) $jila['prant_id'] !== $prantId) {
                    return redirect()->to(site_url('rp/' . $token))->withInput()->with('error', 'Select a valid Jila for the chosen Prant.');
                }
            }
            if (in_array($picker['type'], ['cascade', 'prant', 'jila'], true)) {
                if (! $prakhandId) {
                    return redirect()->to(site_url('rp/' . $token))->withInput()->with('error', 'Select a Prakhand.');
                }
                $prakhand = (new \App\Models\PrakhandModel())->find($prakhandId);
                if (! $prakhand || (int) $prakhand['jila_id'] !== $jilaId) {
                    return redirect()->to(site_url('rp/' . $token))->withInput()->with('error', 'Select a valid Prakhand for the chosen Jila.');
                }
            }
        }

        if (! $prantId) {
            return redirect()->to(site_url('rp/' . $token))
                ->with('error', "This registration link isn't set up correctly — please contact whoever shared it with you.");
        }

        $rules = [
            'member_first_name' => 'required|min_length[2]|max_length[100]',
            'member_phone'      => 'required|regex_match[/^[6-9][0-9]{9}$/]',
            'age_or_dob'        => 'required|max_length[30]',
            'address'           => 'required|max_length[255]',
            'email'             => 'permit_empty|valid_email',
            'amount'            => 'required|numeric|greater_than[0]',
            'gender'            => 'required',
        ];

        if (! empty($post['member_pan'])) {
            $post['member_pan'] = strtoupper(trim($post['member_pan']));
        }

        // Same pan_threshold rule as EnrolmentController::prepareEnrolmentData()
        // — null means never required by amount; a numeric value means
        // required once the (effective, floor-applied) amount exceeds it.
        if ($programme['pan_threshold'] !== null) {
            $effectiveAmount = (float) ($post['amount'] ?? 0);
            if (($programme['mode'] ?? null) === 'min') {
                $effectiveAmount = max($effectiveAmount, (float) $programme['rate']);
            }
            if ($effectiveAmount > (float) $programme['pan_threshold']) {
                $rules['member_pan'] = 'required|regex_match[/^[A-Z]{5}[0-9]{4}[A-Z]$/]';
            }
        }

        if (! $this->validateData($post, $rules)) {
            return redirect()->to(site_url('rp/' . $token))->withInput()->with('errors', $this->validator->getErrors());
        }

        // Minimum age is configurable per programme (Masters → Programmes
        // → Edit, min_age) — null/0 means no floor at all, same convention
        // as EnrolmentController::prepareEnrolmentData().
        $programmeMinAge = (int) ($programme['min_age'] ?? 0);
        if ($programmeMinAge > 0) {
            $age = \App\Libraries\Enrolment\AgeParser::yearsFromInput($post['age_or_dob']);
            if ($age === null || $age < $programmeMinAge) {
                return redirect()->to(site_url('rp/' . $token))->withInput()
                    ->with('error', 'Must be at least ' . $programmeMinAge . ' years old — enter a valid age or date of birth.');
            }
        }

        $phoneDigits = preg_replace('/\D/', '', (string) $post['member_phone']);
        // No duplicate-phone restriction here, unlike Hithachintak — a
        // repeat contribution to a donation programme is expected, not an
        // error.

        $familyMembers = [];
        if (! empty($programme['supports_family_members'])) {
            $familyFirstNames  = $post['family_first_name'] ?? [];
            $familyAges        = $post['family_age'] ?? [];
            $familyProfessions = $post['family_profession'] ?? [];
            $familyContacts    = $post['family_contact'] ?? [];
            $familyGenders     = $post['family_gender'] ?? [];
            foreach ($familyFirstNames as $i => $firstName) {
                if (trim((string) $firstName) === '') {
                    continue;
                }
                if ($programmeMinAge > 0) {
                    $fmAge = \App\Libraries\Enrolment\AgeParser::yearsFromInput($familyAges[$i] ?? null);
                    if ($fmAge === null || $fmAge < $programmeMinAge) {
                        return redirect()->to(site_url('rp/' . $token))->withInput()
                            ->with('error', 'Family member ' . ($i + 1) . ': must be at least ' . $programmeMinAge . ' years old — enter a valid age or date of birth.');
                    }
                }
                $familyMembers[] = [
                    'first_name'     => trim((string) $firstName),
                    'last_name'      => '',
                    'age_or_dob'     => $familyAges[$i] ?? null,
                    'profession'     => $familyProfessions[$i] ?? null,
                    'contact_number' => $familyContacts[$i] ?? null,
                    'gender'         => $familyGenders[$i] ?? null,
                ];
            }
        }

        $data = [
            'programme_code'    => $programme['code'],
            'prant_id'          => $prantId,
            'jila_id'           => $jilaId,
            'prakhand_id'       => $prakhandId,
            'language'          => 'en',
            'payment_mode'      => 'online',
            'member_first_name' => trim((string) $post['member_first_name']),
            'member_last_name'  => '',
            'member_phone'      => $phoneDigits,
            'age_or_dob'        => $post['age_or_dob'],
            'gender'            => $post['gender'],
            'profession'        => $post['profession'] ?? null,
            'address'           => $post['address'],
            'pincode'           => $post['pincode'] ?? null,
            'email'             => $post['email'] ?? null,
            'pan'               => $post['member_pan'] ?? null,
            'amount'            => $post['amount'],
            'family_members'    => $familyMembers,
        ];

        try {
            $enrolment = $this->service()->start($data, $owner);
        } catch (\InvalidArgumentException $e) {
            return redirect()->to(site_url('rp/' . $token))->withInput()->with('error', $e->getMessage());
        }

        // Same session-tie pattern as store() above — see its comment.
        session()->set('public_enrol_' . $enrolment->id, $token);

        (new AuditLogModel())->record($owner->id, 'programme_self_registered', 'enrolment', $enrolment->id, [
            'via_programme_referral_token' => $token, 'programme_code' => $programme['code'],
        ]);

        return redirect()->to(site_url('rp/' . $token . '/payment/' . $enrolment->id) . '?auto=1');
    }

    /** Mirrors authorizePublicEnrolment() above, for the generic per-programme token. */
    private function authorizeProgrammeEnrolment(string $token, int $id): ?object
    {
        $ctx = $this->resolveProgrammeOwner($token);
        if (! $ctx || session()->get('public_enrol_' . $id) !== $token) {
            return null;
        }
        $owner = $ctx['owner'];

        $enrolment = (new EnrolmentModel())->find($id);
        if (! $enrolment || (int) $enrolment->collected_by_user_id !== $owner->id) {
            return null;
        }

        return (object) ['owner' => $owner, 'programme' => $ctx['programme'], 'enrolment' => $enrolment];
    }

    public function showProgrammePayment($token, $id)
    {
        $token = (string) $token;
        $id    = (int) $id;

        $ctx = $this->authorizeProgrammeEnrolment($token, $id);
        if (! $ctx) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $enrolment = $ctx->enrolment;

        if ($enrolment->hasReceipt()) {
            return redirect()->to(base_url('h/rid=' . $enrolment->public_token));
        }

        $availableGateways = $this->service()->availableGatewaysForPrant($enrolment->prant_id);

        return view('referral/payment', [
            'title'             => 'Complete your payment',
            'token'             => $token,
            'enrolment'         => $enrolment,
            'gatewayReady'      => $availableGateways !== [],
            'availableGateways' => $availableGateways,
            'autoPay'           => (bool) $this->request->getGet('auto') && count($availableGateways) === 1,
            'linkPrefix'        => 'rp',
        ]);
    }

    public function payProgrammeUpi($token, $id)
    {
        $token = (string) $token;
        $id    = (int) $id;

        $ctx = $this->authorizeProgrammeEnrolment($token, $id);
        if (! $ctx) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $enrolment = $ctx->enrolment;
        $programme = $ctx->programme;

        $gateway = $this->resolveGatewayChoice($enrolment->prant_id, $this->request->getPost('gateway'));
        if (! $gateway) {
            return redirect()->to(site_url('rp/' . $token . '/payment/' . $id))
                ->with('error', "Online payment isn't available right now — please try again shortly.");
        }

        $order = $this->service()->createOnlineOrder(
            $enrolment,
            $gateway,
            site_url("rp/{$token}/payment/{$id}/pay/return"),
            base_url("webhooks/{$gateway}/{$enrolment->prant_id}")
        );
        if (! $order) {
            return redirect()->to(site_url('rp/' . $token . '/payment/' . $id))
                ->with('error', "Online payment isn't available right now — please try again shortly.");
        }

        return view('referral/checkout', [
            'title'               => 'Redirecting you to payment',
            'token'               => $token,
            'enrolment'           => $enrolment,
            'order'               => $order,
            'returnUrl'           => site_url("rp/{$token}/payment/{$id}/pay/return"),
            'cashfreeEnv'         => ENVIRONMENT === 'production' ? 'production' : 'sandbox',
            'inAppBrowser'        => detect_inapp_browser($this->request->getUserAgent()->getAgentString()),
            'checkoutDescription' => $programme['name'],
        ]);
    }

    public function payProgrammeReturn($token, $id)
    {
        $token = (string) $token;
        $id    = (int) $id;

        $ctx = $this->resolveProgrammeOwner($token);
        if (! $ctx) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $owner = $ctx['owner'];

        $enrolment = (new EnrolmentModel())->find($id);
        if (! $enrolment || (int) $enrolment->collected_by_user_id !== $owner->id) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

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

        return redirect()->to(site_url('rp/' . $token . '/payment/' . $id));
    }
}
