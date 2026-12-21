<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddProgrammeRulesConfig extends Migration
{
    public function up()
    {
        $this->forge->addColumn('programmes', [
            'min_age'                 => ['type' => 'INT', 'null' => true, 'after' => 'is_recurring'],
            'supports_family_members' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'after' => 'min_age'],
            'pan_threshold'           => ['type' => 'DECIMAL', 'constraint' => '10,2', 'null' => true, 'after' => 'supports_family_members'],
        ]);

        // Preserve exactly what was previously hardcoded in
        // EnrolmentController: Hithachintak keeps its 15-year floor and
        // family members; every recurring (Autopay) programme keeps PAN
        // unconditionally required (threshold 0 -- amount is always > 0);
        // every other existing programme keeps the ₹2,000 PAN threshold
        // shipped earlier this session.
        $db = db_connect();
        $db->table('programmes')->where('code', 'hc')->update(['min_age' => 15, 'supports_family_members' => 1]);
        $db->table('programmes')->where('is_recurring', 1)->update(['pan_threshold' => 0]);
        $db->table('programmes')->where('code !=', 'hc')->where('is_recurring', 0)->update(['pan_threshold' => 2000]);
    }

    public function down()
    {
        $this->forge->dropColumn('programmes', ['min_age', 'supports_family_members', 'pan_threshold']);
    }
}
