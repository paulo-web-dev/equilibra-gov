<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guide of the web interface: when the user finished (or skipped) the
 * first-access tour, and when the public body first opened a contract report
 * (last step of its progress checklist).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('onboarded_at')->nullable()->after('role');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->timestamp('first_report_viewed_at')->nullable()->after('state');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('onboarded_at'));
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('first_report_viewed_at'));
    }
};
