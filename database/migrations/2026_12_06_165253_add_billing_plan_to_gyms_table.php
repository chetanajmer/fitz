<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fitnix plan per gym, set by the super admin: a flat monthly fee and free trial months counted from the
 * gym's registration date. Null follows the platform defaults (default_monthly_fee / default_trial_months).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gyms', function (Blueprint $table) {
            $table->decimal('monthly_fee', 10, 2)->nullable()->after('status_reason');
            $table->unsignedTinyInteger('trial_months')->nullable()->after('monthly_fee');
        });
    }

    public function down(): void
    {
        Schema::table('gyms', function (Blueprint $table) {
            $table->dropColumn(['monthly_fee', 'trial_months']);
        });
    }
};
