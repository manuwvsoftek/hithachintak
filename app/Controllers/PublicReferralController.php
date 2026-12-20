<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Entities\User;
use App\Libraries\Enrolment\EnrolmentService;
use App\Models\AuditLogModel;
use App\Models\EnrolmentModel;
use App\Models\ProgrammeModel;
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
     * owner. A Karyakarta is always locked to one Prakhand — no picker.
     * An Admin whose own assignment collapses to a single Prant/Jila/
     * Prakhand (the common case) needs no picker either — same silent
     * auto-fill as any other link. Only an Admin genuinely assigned to
     * MORE THAN ONE Prant/Jila/Prakhand (or Super/Dev Admin, unassigned
     * to any) gets a picker, scoped to just their own assigned locations
     * — a small, finite, pre-rendered list (never the full location
     * tree), so the public form never needs a login-gated location
     * lookup endpoint. store() re-validates the submitted choice against
     * this exact same list — never trusts a client-submitted id as-is.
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
     * @return array{type: 'none'|'prant'|'jila'|'prakhand'|'cascade', top: list<array>, jilas: list<array>, prakhands: list<array>, prant_id: ?int, jila_id: ?int, prakhand_id: ?int}
     */
    private function buildLocationPicker(User $owner): array
    {
        $jilaModel     = new \App\Models\JilaModel();
        $prakhandModel = new \App\Models\PrakhandModel();

        if ($owner->role === User::ROLE_KARYAKARTA) {
            return ['type' => 'none', 'top' => [], 'jilas' => [], 'prakhands' => [], 'prant_id' => $owner->prant_id, 'jila_id' => $owner->jila_id, 'prakhand_id' => $owner->prakhand_id];
        }

        if ($owner->hasGlobalAccess()) {
            // Unassigned to any single location, unlike every other role
            // here — the only case whose entry point is the full Prant
            // list rather than an owner-restricted slice.
            $prants    = (new \App\Models\PrantModel())->orderBy('name', 'ASC')->findAll();
            $jilas     = $jilaModel->orderBy('name', 'ASC')->findAll();
            $prakhands = $prakhandModel->orderBy('name', 'ASC')->findAll();

            return [
                'type'      => 'cascade',
                'top'       => array_map(static fn ($p) => ['id' => $p['id'], 'name' => $p['name']], $prants),
                'jilas'     => array_map(static fn ($j) => ['id' => $j['id'], 'name' => $j['name'], 'prant_id' => $j['prant_id']], $jilas),
                'prakhands' => array_map(static fn ($pk) => ['id' => $pk['id'], 'name' => $pk['name'], 'jila_id' => $pk['jila_id']], $prakhands),
                'prant_id'  => null, 'jila_id' => null, 'prakhand_id' => null,
            ];
        }

        if (in_array($owner->role, [User::ROLE_PRANTA_ADMIN, User::ROLE_KENDREEYA_ADMIN], true)) {
            $ids = \App\Libraries\Rbac\LocationScope::prantIds($owner);
            if (is_array($ids) && count($ids) === 1) {
                return ['type' => 'none', 'top' => [], 'jilas' => [], 'prakhands' => [], 'prant_id' => $ids[0], 'jila_id' => null, 'prakhand_id' => null];
            }
            $prantModel = new \App\Models\PrantModel();
            $prants     = $ids === null ? $prantModel->orderBy('name', 'ASC')->findAll() : $prantModel->whereIn('id', $ids)->orderBy('name', 'ASC')->findAll();
            $jilas      = $jilaModel->orderBy('name', 'ASC')->findAll();
            $prakhands  = $prakhandModel->orderBy('name', 'ASC')->findAll();

            return [
                'type'      => 'prant',
                'top'       => array_map(static fn ($p) => ['id' => $p['id'], 'name' => $p['name']], $prants),
                'jilas'     => array_map(static fn ($j) => ['id' => $j['id'], 'name' => $j['name'], 'prant_id' => $j['prant_id']], $jilas),
                'prakhands' => array_map(static fn ($pk) => ['id' => $pk['id'], 'name' => $pk['name'], 'jila_id' => $pk['jila_id']], $prakhands),
                'prant_id'  => null, 'jila_id' => null, 'prakhand_id' => null,
            ];
        }

        if ($owner->role === User::ROLE_SUB_ADMIN) {
            $ids = \App\Libraries\Rbac\LocationScope::jilaIds($owner);
            if (is_array($ids) && count($ids) === 1) {
                $jila = $jilaModel->find($ids[0]);

                return ['type' => 'none', 'top' => [], 'jilas' => [], 'prakhands' => [], 'prant_id' => $jila['prant_id'] ?? null, 'jila_id' => $ids[0], 'prakhand_id' => null];
            }
            $jilas     = $ids === null ? $jilaModel->orderBy('name', 'ASC')->findAll() : $jilaModel->whereIn('id', $ids)->orderBy('name', 'ASC')->findAll();
            $prakhands = $prakhandModel->orderBy('name', 'ASC')->findAll();

            return [
                'type'      => 'jila',
                'top'       => array_map(static fn ($j) => ['id' => $j['id'], 'name' => $j['name'], 'prant_id' => $j['prant_id']], $jilas),
                'jilas'     => [],
                'prakhands' => array_map(static fn ($pk) => ['id' => $pk['id'], 'name' => $pk['name'], 'jila_id' => $pk['jila_id']], $prakhands),
                'prant_id'  => null, 'jila_id' => null, 'prakhand_id' => null,
            ];
        }

        if ($owner->role === User::ROLE_PRAKHAND_ADMIN) {
            $ids = \App\Libraries\Rbac\LocationScope::prakhandIds($owner);
            if (is_array($ids) && count($ids) === 1) {
                $prakhand = $prakhandModel->find($ids[0]);
                $jila     = $prakhand ? $jilaModel->find($prakhand['jila_id']) : null;

                return ['type' => 'none', 'top' => [], 'jilas' => [], 'prakhands' => [], 'prant_id' => $jila['prant_id'] ?? null, 'jila_id' => $prakhand['jila_id'] ?? null, 'prakhand_id' => $ids[0]];
            }
            $prakhands = $ids === null ? $prakhandModel->orderBy('name', 'ASC')->findAll() : $prakhandModel->whereIn('id', $ids)->orderBy('name', 'ASC')->findAll();
            $top       = [];
            foreach ($prakhands as $pk) {
                $jila  = $jilaModel->find($pk['jila_id']);
                $top[] = ['id' => $pk['id'], 'name' => $pk['name'], 'jila_id' => $pk['jila_id'], 'prant_id' => $jila['prant_id'] ?? null];
            }

            // Prakhand is the finest tier — nothing left to narrow below it.
            return ['type' => 'prakhand', 'top' => $top, 'jilas' => [], 'prakhands' => [], 'prant_id' => null, 'jila_id' => null, 'prakhand_id' => null];
        }

        return ['type' => 'none', 'top' => [], 'jilas' => [], 'prakhands' => [], 'prant_id' => $owner->prant_id, 'jila_id' => $owner->jila_id, 'prakhand_id' => $owner->prakhand_id];
    }

    public function showForm($token)
    {
        $owner = $this->resolveOwner((string) $token);
        if (! $owner) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $picker     = $this->buildLocationPicker($owner);
        $brokenLink = ($picker['type'] === 'none' && ! $picker['prant_id']) || ($picker['type'] !== 'none' && $picker['top'] === []);

        return view('referral/form', [
            'title'          => 'Register as Hithachintak',
            'token'          => $token,
            'owner'          => $owner,
            'programme'      => (new ProgrammeModel())->byCode('hc'),
            'locationPicker' => $picker,
            'brokenLink'     => $brokenLink,
            'professions'    => \App\Controllers\EnrolmentController::PROFESSIONS,
        ]);
    }

    public function store($token)
    {
        $token = (string) $token;
        $owner = $this->resolveOwner($token);
        if (! $owner) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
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
            'title'        => 'Redirecting you to payment',
            'token'        => $token,
            'enrolment'    => $enrolment,
            'order'        => $order,
            'returnUrl'    => site_url("r/{$token}/payment/{$id}/pay/return"),
            'cashfreeEnv'  => ENVIRONMENT === 'production' ? 'production' : 'sandbox',
            'inAppBrowser' => detect_inapp_browser($this->request->getUserAgent()->getAgentString()),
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
}
