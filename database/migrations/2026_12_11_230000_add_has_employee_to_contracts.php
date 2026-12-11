<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            // Contractor has an employee in the execution: null = not informed.
            // Decides the workweek (EC 141/2026) for MEI and Simples Nacional.
            $table->boolean('has_employee')->nullable()->after('cct_monthly_divisor');
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropColumn('has_employee');
        });
    }
};
