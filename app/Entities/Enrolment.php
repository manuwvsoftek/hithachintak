<?php

declare(strict_types=1);

namespace App\Entities;

use CodeIgniter\Entity\Entity;

class Enrolment extends Entity
{
    public const STATUS_OTP_PENDING        = 'otp_pending';
    public const STATUS_AWAITING_PAYMENT   = 'awaiting_payment';
    public const STATUS_PAID               = 'paid';
    public const STATUS_CASH_COLLECTED     = 'cash_collected';
    public const STATUS_CASH_PENDING_REMIT = 'cash_pending_remit';
    public const STATUS_REMITTED           = 'remitted';
    public const STATUS_FAILED             = 'failed';
    public const STATUS_CANCELLED          = 'cancelled';
    /** Cheque received and acknowledged, not yet confirmed cleared by the bank — no receipt yet, see EnrolmentService::markChequeCollected()/confirmChequeCleared(). */
    public const STATUS_CHEQUE_PENDING_CLEARANCE = 'cheque_pending_clearance';

    /**
     * A receipt has actually been issued — see hasReceipt(). Deliberately
     * excludes cash_collected: Hithachintak cash sitting with a Karyakarta
     * gets no receipt until they remit it onward (see
     * EnrolmentService::markCashCollected()/confirmGatewayCashRemittance()),
     * so counting it here would inflate the Enrolments register's headcount
     * and Total Amount with money that isn't receipted yet. The "paid" set
     * shown in the Enrolments register and the Dashboard's headcount.
     */
    public const RECEIPTED_STATUSES = [
        self::STATUS_PAID, self::STATUS_CASH_PENDING_REMIT, self::STATUS_REMITTED,
    ];

    /**
     * Money already taken from the member, whether a receipt has been
     * issued yet or not — RECEIPTED_STATUSES plus cash_collected (cash
     * sitting with a Karyakarta, awaiting their own instant remittance)
     * and cheque_pending_clearance (a cheque physically in hand, awaiting
     * bank clearance — see markChequeCollected()). Use this for "money
     * collected" figures (e.g. the Dashboard's Amount Collected tile);
     * use RECEIPTED_STATUSES for anything that should only count
     * enrolments with an actual receipt.
     */
    public const COLLECTED_STATUSES = [
        self::STATUS_PAID, self::STATUS_CASH_COLLECTED, self::STATUS_CASH_PENDING_REMIT, self::STATUS_REMITTED,
        self::STATUS_CHEQUE_PENDING_CLEARANCE,
    ];

    /** Started but not yet paid — neither receipted nor abandoned (failed/cancelled are neither). */
    public const AWAITING_STATUSES = [self::STATUS_OTP_PENDING, self::STATUS_AWAITING_PAYMENT];

    protected $casts = [
        'id'                   => 'integer',
        'member_id'            => 'integer',
        'programme_id'         => 'integer',
        'prant_id'             => 'integer',
        'jila_id'              => '?integer',
        'prakhand_id'          => '?integer',
        'collected_by_user_id' => 'integer',
        'amount'               => 'float',
        'otp_attempts'         => 'integer',
    ];

    public function isPaid(): bool
    {
        return in_array($this->attributes['status'], [self::STATUS_PAID, self::STATUS_REMITTED], true);
    }

    /**
     * A receipt exists once money has changed hands — paid online, cash
     * collected (even before remittance, for non-Hithachintak programmes),
     * or remitted (Hithachintak cash, receipt withheld until then).
     */
    public function hasReceipt(): bool
    {
        return ! empty($this->attributes['receipt_no']);
    }
}
