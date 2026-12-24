<?php

declare(strict_types=1);

namespace App\Models;

use App\Entities\Enrolment;
use App\Entities\User;
use App\Libraries\Rbac\LocationScope;
use CodeIgniter\Model;

class EnrolmentModel extends Model
{
    protected $table         = 'enrolments';
    protected $primaryKey    = 'id';
    protected $returnType    = Enrolment::class;
    protected $useTimestamps = true;

    protected $allowedFields = [
        'receipt_no', 'public_token', 'member_id', 'programme_id', 'prant_id', 'jila_id', 'prakhand_id',
        'collected_by_user_id', 'amount', 'language', 'payment_mode', 'payment_gateway', 'status',
        'cashfree_order_id', 'cashfree_payment_id', 'cashfree_order_status', 'razorpay_order_id', 'razorpay_payment_id', 'razorpay_order_status', 'autopay_subscription_id',
        'otp_code_hash', 'otp_expires_at', 'otp_attempts', 'otp_verified_at',
        'paid_at', 'receipt_sent_whatsapp_at', 'receipt_sent_email_at', 'receipt_sent_sms_at',
        'cheque_number', 'cheque_bank_name', 'cheque_branch', 'cheque_date',
    ];

    /**
     * Restricts a query to what the given actor's hierarchy level is
     * allowed to see: Super Admin/Dev Admin = all, Pranta Admin = their
     * Prant OR anything they personally collected, Sub Admin = their
     * Jila OR their own collections, Prakhand Admin = their Prakhand OR
     * their own collections, Karyakarta = only their own collections.
     *
     * An Admin tier (Pranta/Kendreeya/Sub/Prakhand) isn't locked to their
     * own location on the New Enrolment form the way a Karyakarta is —
     * they get free-choice Prant/Jila/Prakhand pickers, so they can (by
     * design or by mis-click) enter an enrolment filed under a location
     * outside their own assignment. Without the "OR I personally
     * collected it" half, that enrolment would vanish from every one of
     * this method's callers (the main Enrolments list, Dashboard, CSV
     * export, Drafts/Awaiting Payment, authorize() for Continue/View)
     * the moment it saved — visible to whoever administers that other
     * location, invisible to the person who actually entered it. This is
     * one unconditional rule applied everywhere this method is used,
     * rather than a flag some call sites remember to pass and others
     * don't — the gap that caused the bug in the first place.
     */
    public function scopedTo(User $actor)
    {
        $builder = $this;

        if ($actor->hasGlobalAccess()) {
            return $builder;
        }

        // Column names qualified with the table — withDetails() joins
        // `users`, which (since the Prakhand Admin tier) also carries its
        // own prant_id/jila_id/prakhand_id columns, so an unqualified
        // where() here is ambiguous the moment both are in the query.
        // LocationScope handles the None-vs-set-vs-single distinction for
        // a role that's been assigned multiple (or "all") of its own
        // tier — null means unrestricted at that tier, skip the where().
         if (in_array($actor->role, [User::ROLE_PRANTA_ADMIN, User::ROLE_KENDREEYA_ADMIN], true)) {
            $ids = LocationScope::prantIds($actor);
            if ($ids === null) {
                return $builder;
            }

            return $builder->groupStart()
                ->whereIn('enrolments.prant_id', $ids)
                ->orWhere('enrolments.collected_by_user_id', $actor->id)
                ->groupEnd();
        }

        if ($actor->role === User::ROLE_SUB_ADMIN) {
            $ids = LocationScope::jilaIds($actor);
            if ($ids === null) {
                return $builder;
            }

            return $builder->groupStart()
                ->whereIn('enrolments.jila_id', $ids)
                ->orWhere('enrolments.collected_by_user_id', $actor->id)
                ->groupEnd();
        }

        if ($actor->role === User::ROLE_PRAKHAND_ADMIN) {
            $ids = LocationScope::prakhandIds($actor);
            if ($ids === null) {
                return $builder;
            }

            return $builder->groupStart()
                ->whereIn('enrolments.prakhand_id', $ids)
                ->orWhere('enrolments.collected_by_user_id', $actor->id)
                ->groupEnd();
        }

        return $builder->where('enrolments.collected_by_user_id', $actor->id);
    }

    public function withDetails()
    {
        return $this->select('enrolments.*, members.name AS member_name, members.phone AS member_phone,
                members.email AS member_email, members.pan AS member_pan,
                programmes.name AS programme_name, programmes.code AS programme_code,
                prants.name AS prant_name, jilas.name AS jila_name, prakhands.name AS prakhand_name,
                users.name AS karyakarta_name')
            ->joinDetails();
    }

    /**
     * Just the joins withDetails() needs for its WHERE/filter columns
     * (programmes.code, members.name, users.name, …), without its big
     * SELECT list. select() on the query builder only ever appends, so
     * stacking a narrow select() on top of withDetails() silently selects
     * both lists together — use this instead for a query that only needs
     * one or two columns (e.g. a DISTINCT lookup).
     */
    public function joinDetails()
    {
        return $this->join('members', 'members.id = enrolments.member_id')
            ->join('programmes', 'programmes.id = enrolments.programme_id')
            ->join('prants', 'prants.id = enrolments.prant_id')
            ->join('jilas', 'jilas.id = enrolments.jila_id', 'left')
            ->join('prakhands', 'prakhands.id = enrolments.prakhand_id', 'left')
            ->join('users', 'users.id = enrolments.collected_by_user_id');
    }

    public function recentForDashboard(User $actor, int $limit = 5): array
    {
        return $this->scopedTo($actor)
            ->withDetails()
            ->whereIn('enrolments.status', Enrolment::RECEIPTED_STATUSES)
            ->orderBy('enrolments.created_at', 'DESC')
            ->limit($limit)
            ->findAll();
    }

    /**
     * Whether this phone number already has a live Hithachintak enrolment
     * (as the primary member — family members live in a separate table
     * and never trigger this check). A failed/cancelled attempt doesn't
     * count as "already registered", so the same number can try again.
     */
    public function hasActiveHithachintak(string $phone): bool
    {
        return $this->select('enrolments.id')
            ->join('members', 'members.id = enrolments.member_id')
            ->join('programmes', 'programmes.id = enrolments.programme_id')
            ->where('programmes.code', 'hc')
            ->where('members.phone', $phone)
            ->whereIn('enrolments.status', Enrolment::COLLECTED_STATUSES)
            ->countAllResults() > 0;
    }

     public function cancelStaleAwaitingHithachintak(string $phone, int $actorId): void
    {
        $stale = $this->select('enrolments.id')
            ->join('members', 'members.id = enrolments.member_id')
            ->join('programmes', 'programmes.id = enrolments.programme_id')
            ->where('programmes.code', 'hc')
            ->where('members.phone', $phone)
            ->whereIn('enrolments.status', Enrolment::AWAITING_STATUSES)
            ->findAll();

        foreach ($stale as $enrolment) {
            $this->update($enrolment->id, ['status' => Enrolment::STATUS_CANCELLED]);
            (new \App\Models\AuditLogModel())->record($actorId, 'awaiting_removed', 'enrolment', $enrolment->id, ['reason' => 'superseded_by_new_hc_enrolment']);
        }
    }

    /**
     * The most recent receipted enrolment for a member phone — used by
     * the public "Find My Receipt" phone lookup (PublicReceiptController::
     * findByPhone()), for a visitor who has their mobile number but not
     * the per-receipt token link. receipt_no IS NOT NULL is the same
     * "a receipt actually exists" check hasCompletedHithachintak() uses,
     * but not restricted to any one programme — this lookup serves every
     * programme's receipts, not just Hithachintak's. enrolments.* is
     * selected explicitly so the members join (needed only to match on
     * phone) doesn't shadow any same-named enrolments column.
     */
    public function mostRecentReceiptedByPhone(string $phone): ?Enrolment
    {
        return $this->select('enrolments.*')
            ->join('members', 'members.id = enrolments.member_id')
            ->where('members.phone', $phone)
            ->where('enrolments.receipt_no IS NOT NULL')
            ->orderBy('enrolments.paid_at', 'DESC')
            ->orderBy('enrolments.id', 'DESC')
            ->first();
    }

    /**
     * Same as mostRecentReceiptedByPhone(), but scoped to one programme —
     * used by the per-programme "Find My Receipt" lookup (e.g. drn/lookup)
     * so a donor who has given to more than one programme always lands on
     * THAT programme's own latest receipt, never a different programme's
     * more recent one. Deliberately a separate method rather than an
     * optional parameter on mostRecentReceiptedByPhone() — that one is
     * still used as-is by the original, programme-agnostic h/lookup.
     */
    public function mostRecentReceiptedByPhoneForProgramme(string $phone, int $programmeId): ?Enrolment
    {
        return $this->select('enrolments.*')
            ->join('members', 'members.id = enrolments.member_id')
            ->where('members.phone', $phone)
            ->where('enrolments.programme_id', $programmeId)
            ->where('enrolments.receipt_no IS NOT NULL')
            ->orderBy('enrolments.paid_at', 'DESC')
            ->orderBy('enrolments.id', 'DESC')
            ->first();
    }

    /**
     * Whether this phone number has a *receipted* Hithachintak enrolment —
     * used to gate every Admin/Karyakarta account into completing their
     * own Hithachintak self-enrolment before they can enrol anyone else.
     * Stricter than hasActiveHithachintak(): merely starting (OTP-pending,
     * awaiting payment) doesn't count as "done" here.
     */
    public function hasCompletedHithachintak(string $phone): bool
    {
        return $this->select('enrolments.id')
            ->join('members', 'members.id = enrolments.member_id')
            ->join('programmes', 'programmes.id = enrolments.programme_id')
            ->where('programmes.code', 'hc')
            ->where('members.phone', $phone)
            ->where("enrolments.receipt_no IS NOT NULL")
            ->countAllResults() > 0;
    }
}
