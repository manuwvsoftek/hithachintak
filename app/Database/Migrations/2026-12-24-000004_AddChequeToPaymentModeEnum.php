<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Same bug as 2026-12-24-000003 (the status enum), on a second column:
 * enrolments.payment_mode is ALSO a MySQL ENUM('upi','qr','cash','autopay')
 * that was never widened to include 'cheque'. Every markChequeCollected()
 * call silently had its payment_mode update rejected and blanked to '' —
 * including rows that have since been correctly reconciled to 'paid' via
 * confirmChequeCleared() (which only ever touches status/paid_at, never
 * payment_mode, so a blank payment_mode survives reconciliation untouched).
 * This widens the enum and repairs every row the bug already hit,
 * identified by having cheque_number set but no payment_mode — regardless
 * of whether it's still pending or has since gone on to be reconciled or
 * bounced.
 */
class AddChequeToPaymentModeEnum extends Migration
{
    public function up()
    {
        $this->db->query(
            "ALTER TABLE enrolments MODIFY payment_mode ENUM('upi','qr','cash','autopay','cheque') NULL DEFAULT NULL"
        );

        $this->db->table('enrolments')
            ->where('cheque_number IS NOT NULL')
            ->groupStart()
                ->where('payment_mode', '')
                ->orWhere('payment_mode', null)
            ->groupEnd()
            ->update(['payment_mode' => 'cheque']);
    }

    public function down()
    {
        $this->db->query(
            "ALTER TABLE enrolments MODIFY payment_mode ENUM('upi','qr','cash','autopay') NULL DEFAULT NULL"
        );
    }
}
