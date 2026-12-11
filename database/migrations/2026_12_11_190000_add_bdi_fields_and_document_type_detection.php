<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Etapa 4b:
| - BDI breakdown on the contract (percentages, 4 places);
| - document type detected by the AI (type may now come from the user or the AI);
| - confidence of the current value of each field (IA, Receita, ECF, BDI…).
*/
return new class extends Migration
{
    private const BDI = ['bdi_rate', 'pis_rate', 'cofins_rate', 'pis_cofins_rate', 'cprb_rate', 'irpj_csll_rate', 'profit_rate', 'overhead_rate'];

    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            foreach (self::BDI as $column) {
                $table->decimal($column, 7, 4)->nullable(); // %
            }
        });

        Schema::table('contract_documents', function (Blueprint $table) {
            $table->string('type', 30)->nullable()->change();          // null until the AI detects it
            $table->string('type_source', 10)->default('usuario');      // usuario | ia
            $table->string('detected_type', 30)->nullable();
            $table->text('detected_type_reason')->nullable();
        });

        Schema::table('extracted_fields', function (Blueprint $table) {
            $table->string('confidence', 10)->nullable()->after('source_detail');
        });

        Schema::table('extracted_field_revisions', function (Blueprint $table) {
            $table->string('confidence', 10)->nullable()->after('source_detail');
        });
    }

    public function down(): void
    {
        Schema::table('extracted_field_revisions', fn (Blueprint $table) => $table->dropColumn('confidence'));
        Schema::table('extracted_fields', fn (Blueprint $table) => $table->dropColumn('confidence'));
        Schema::table('contract_documents', function (Blueprint $table) {
            $table->dropColumn(['type_source', 'detected_type', 'detected_type_reason']);
        });
        Schema::table('contracts', fn (Blueprint $table) => $table->dropColumn(self::BDI));
    }
};
