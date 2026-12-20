<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddReferralTokenToUsers extends Migration
{
    public function up()
    {
        $this->forge->addColumn('users', [
            'referral_token' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('users', ['referral_token']);
    }
}
