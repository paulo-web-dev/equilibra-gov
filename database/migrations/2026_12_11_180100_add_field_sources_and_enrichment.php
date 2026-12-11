<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Origin of every field value (ia | receita | ibge | usuario), on the field and
| on each audit entry, and the result of the automatic enrichment of a draft
| (Receita via BrasilAPI, IBGE) with its alerts.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('extracted_fields', function (Blueprint $table) {
            $table->string('source', 10)->default('ia')->after('value');
            $table->string('source_detail')->nullable()->after('source');
        });

        Schema::table('extracted_field_revisions', function (Blueprint $table) {
            $table->string('source', 10)->default('usuario')->after('user_id');
            $table->string('source_detail')->nullable()->after('source');
        });

        Schema::table('contracts', function (Blueprint $table) {
            $table->json('enrichment')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contracts', fn (Blueprint $table) => $table->dropColumn('enrichment'));
        Schema::table('extracted_field_revisions', fn (Blueprint $table) => $table->dropColumn(['source', 'source_detail']));
        Schema::table('extracted_fields', fn (Blueprint $table) => $table->dropColumn(['source', 'source_detail']));
    }
};
