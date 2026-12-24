<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds cheque as a collectable payment mode: a programme-level toggle
 * (supports_cheque, same configurable-per-programme pattern as min_age/
 * supports_family_members/pan_threshold — see 2026-12-20-000001_
 * AddProgrammeRulesConfig) and the cheque's own identifying details on
 * enrolments itself. A cheque enrolment sits in status
 * cheque_pending_clearance (no receipt yet) until a Prant Admin or above
 * reconciles it as cleared — see EnrolmentService::markChequeCollected()/
 * confirmChequeCleared()/markChequeBounced().
 *
 * Enabled by default only for Dharma Raksha Nidhi (drn) and the Autopay
 * Monthly Donation (amd) — explicitly requested; every other existing
 * programme (hc, mag) is left at 0/unchanged, same data-preserving
 * approach as the earlier programme-rules migration.
 */
class AddChequePayment extends Migration
{
    public function up()
    {
        $this->forge->addColumn('programmes', [
            'supports_cheque' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'null' => false, 'after' => 'pan_threshold'],
        ]);

        $this->forge->addColumn('enrolments', [
            'cheque_number'    => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'cheque_bank_name' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'cheque_branch'    => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'cheque_date'      => ['type' => 'DATE', 'null' => true],
        ]);

        $this->db->table('programmes')->whereIn('code', ['drn', 'amd'])->update(['supports_cheque' => 1]);
    }

    public function down()
    {
        $this->forge->dropColumn('enrolments', ['cheque_number', 'cheque_bank_name', 'cheque_branch', 'cheque_date']);
        $this->forge->dropColumn('programmes', ['supports_cheque']);
    }
}
