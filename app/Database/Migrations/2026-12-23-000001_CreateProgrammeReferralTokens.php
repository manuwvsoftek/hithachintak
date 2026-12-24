<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * One row per (user, programme) pair — a Karyakarta/Admin's own personal
 * self-registration link for a programme OTHER than Hithachintak. The
 * existing users.referral_token column (see AddReferralTokenToUsers) is
 * left untouched and keeps meaning "this owner's Hithachintak link"
 * forever, exactly as already shared — this is a deliberately separate
 * mechanism (own route prefix /rp/<token>, see PublicReferralController)
 * rather than overloading that single column with a programme choice.
 */
class CreateProgrammeReferralTokens extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'      => ['type' => 'INT', 'unsigned' => true],
            'programme_id' => ['type' => 'INT', 'unsigned' => true],
            'token'        => ['type' => 'VARCHAR', 'constraint' => 20],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('token');
        $this->forge->addUniqueKey(['user_id', 'programme_id']);
        $this->forge->createTable('programme_referral_tokens');
    }

    public function down()
    {
        $this->forge->dropTable('programme_referral_tokens');
    }
}
