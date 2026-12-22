<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class AddPendingManagerToVendorAuditsStatus extends Migration
{
    public function up()
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE vendor_audits MODIFY COLUMN status ENUM('scheduled','questionnaire_in_progress','questionnaire_submitted','schedule_proposed','schedule_confirmed','in_progress','need_revision','pending_manager','completed','rejected') NOT NULL DEFAULT 'scheduled'");
        }
    }

    public function down()
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE vendor_audits MODIFY COLUMN status ENUM('scheduled','questionnaire_in_progress','questionnaire_submitted','schedule_proposed','schedule_confirmed','in_progress','need_revision','completed','rejected') NOT NULL DEFAULT 'scheduled'");
        }
    }
}
