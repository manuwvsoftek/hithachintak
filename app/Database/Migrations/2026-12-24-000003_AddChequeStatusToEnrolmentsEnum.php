<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * The earlier cheque migration (2026-12-24-000001_AddChequePayment) added
 * cheque_number/cheque_bank_name/cheque_branch/cheque_date, but missed that
 * enrolments.status is a MySQL ENUM — it never included
 * Enrolment::STATUS_CHEQUE_PENDING_CLEARANCE as a valid value. MySQL's
 * non-strict mode doesn't reject an UPDATE to an enum value it doesn't
 * recognise; it silently stores an empty string instead, which is exactly
 * what happened to every cheque enrolment confirmed before this migration
 * ran (status and payment_mode both went blank, visible via the cheque's
 * own cheque_number still being set correctly — that column isn't an
 * enum). This both widens the enum and repairs any row already broken by it.
 */
class AddChequeStatusToEnrolmentsEnum extends Migration
{
    public function up()
    {
        $this->db->query(
            "ALTER TABLE enrolments MODIFY status ENUM(
                'otp_pending','awaiting_payment','paid','cash_collected',
                'cash_pending_remit','remitted','failed','cancelled',
                'cheque_pending_clearance'
            ) NOT NULL DEFAULT 'otp_pending'"
        );

        // Repair rows the missing enum value already broke: a cheque was
        // recorded (cheque_number set) but status/payment_mode got wiped
        // to '' instead of being saved. Scoped tightly to that exact
        // fingerprint so this never touches an unrelated row.
        $this->db->table('enrolments')
            ->where('cheque_number IS NOT NULL')
            ->where('status', '')
            ->update(['status' => 'cheque_pending_clearance', 'payment_mode' => 'cheque']);
    }

    public function down()
    {
        $this->db->query(
            "ALTER TABLE enrolments MODIFY status ENUM(
                'otp_pending','awaiting_payment','paid','cash_collected',
                'cash_pending_remit','remitted','failed','cancelled'
            ) NOT NULL DEFAULT 'otp_pending'"
        );
    }
}
