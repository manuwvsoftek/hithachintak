<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * The SMS templates screen (Settings & Integrations > SMS) only ever
 * edits existing sms_templates rows — there's no "add a new purpose" UI,
 * so a brand-new DLT-approved template needs its row inserted here. This
 * is Dharma Raksha Nidhi's own receipt-notification template, approved
 * under Sender ID VHPARD, fully static text with no dynamic link (points
 * the donor at the generic drn/lookup page instead of a per-receipt
 * token, sidestepping MSG91's Dynamic URL CTA approval entirely — see
 * EnrolmentService::sendReceiptNotifications()).
 */
class AddDrnSmsTemplate extends Migration
{
    public function up()
    {
        if ($this->db->table('sms_templates')->where('purpose', 'DRN Receipt Notification')->countAllResults() > 0) {
            return;
        }

        $this->db->table('sms_templates')->insert([
            'purpose'           => 'DRN Receipt Notification',
            'dlt_template_id'   => '1777179810461644123',
            'msg91_template_id' => '6b2cfd9bcdaaabd7b404bbf5',
            'status'            => 'approved',
        ]);
    }

    public function down()
    {
        $this->db->table('sms_templates')->where('purpose', 'DRN Receipt Notification')->delete();
    }
}
