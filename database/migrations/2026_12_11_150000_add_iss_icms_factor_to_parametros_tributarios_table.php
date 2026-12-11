<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Share (%) of the ICMS/ISS rates still in force in the period: 100 until
 * 2028, then 90/80/70/60 from 2029 to 2032 and 0 in 2033 (EC 132/2023).
 * Needed to compute the ISS "depois" in every year of the transition.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parametros_tributarios', function (Blueprint $table) {
            $table->decimal('iss_icms_factor', 7, 4)->default('100.0000')->after('government_purchase_reducer');
        });
    }

    public function down(): void
    {
        Schema::table('parametros_tributarios', function (Blueprint $table) {
            $table->dropColumn('iss_icms_factor');
        });
    }
};
