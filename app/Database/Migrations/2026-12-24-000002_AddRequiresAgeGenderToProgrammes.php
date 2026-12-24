<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * requires_age/requires_gender are per-programme toggles for the "Age /
 * DOB" and "Gender" fields on the enrolment form — separate from min_age
 * (which only sets a minimum value, and already implies the field is
 * collected). Defaulting both to 1 keeps every existing programme's
 * current (always-collected) behaviour unchanged; Dharma Raksha Nidhi is
 * the first programme that doesn't need either.
 */
class AddRequiresAgeGenderToProgrammes extends Migration
{
    public function up()
    {
        $this->forge->addColumn('programmes', [
            'requires_age' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
                'after'      => 'min_age',
            ],
            'requires_gender' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 1,
                'after'      => 'requires_age',
            ],
        ]);

        $this->db->query("UPDATE programmes SET requires_age = 0, requires_gender = 0 WHERE code = 'drn'");
    }

    public function down()
    {
        $this->forge->dropColumn('programmes', ['requires_age', 'requires_gender']);
    }
}
