<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| FieldSource "receita_ecf" has 11 characters: string(10) truncates it in
| MySQL/PostgreSQL (SQLite ignores the length). Widen both columns.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('extracted_fields', function (Blueprint $table) {
            $table->string('source', 20)->default('ia')->change();
        });

        Schema::table('extracted_field_revisions', function (Blueprint $table) {
            $table->string('source', 20)->default('usuario')->change();
        });
    }

    public function down(): void
    {
        Schema::table('extracted_fields', function (Blueprint $table) {
            $table->string('source', 10)->default('ia')->change();
        });

        Schema::table('extracted_field_revisions', function (Blueprint $table) {
            $table->string('source', 10)->default('usuario')->change();
        });
    }
};
