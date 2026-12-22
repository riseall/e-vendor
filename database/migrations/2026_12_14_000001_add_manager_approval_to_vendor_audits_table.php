<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddManagerApprovalToVendorAuditsTable extends Migration
{
    public function up()
    {
        Schema::table('vendor_audits', function (Blueprint $table) {
            if (!Schema::hasColumn('vendor_audits', 'manager_approved_by')) {
                $table->unsignedBigInteger('manager_approved_by')->nullable()->after('completed_at');
                $table->foreign('manager_approved_by')->references('id')->on('users')->onDelete('set null');
            }
            if (!Schema::hasColumn('vendor_audits', 'manager_approved_at')) {
                $table->timestamp('manager_approved_at')->nullable()->after('manager_approved_by');
            }
            if (!Schema::hasColumn('vendor_audits', 'manager_note')) {
                $table->text('manager_note')->nullable()->after('manager_approved_at');
            }
        });
    }

    public function down()
    {
        Schema::table('vendor_audits', function (Blueprint $table) {
            if (Schema::hasColumn('vendor_audits', 'manager_approved_by')) {
                $table->dropForeign(['manager_approved_by']);
                $table->dropColumn('manager_approved_by');
            }
            if (Schema::hasColumn('vendor_audits', 'manager_approved_at')) {
                $table->dropColumn('manager_approved_at');
            }
            if (Schema::hasColumn('vendor_audits', 'manager_note')) {
                $table->dropColumn('manager_note');
            }
        });
    }
}
