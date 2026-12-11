<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contract_documents', function (Blueprint $table) {
            // Triage (small model, first page) before the full extraction.
            $table->string('triage_category', 30)->nullable()->after('detected_type_reason');
            $table->text('triage_reason')->nullable()->after('triage_category');
            $table->string('triage_method', 20)->nullable()->after('triage_reason');
            $table->string('triage_model')->nullable()->after('triage_method');
            $table->unsignedInteger('triage_input_tokens')->default(0)->after('triage_model');
            $table->unsignedInteger('triage_output_tokens')->default(0)->after('triage_input_tokens');
            // Message Batches API (queue flow).
            $table->string('extraction_batch_id')->nullable()->after('extraction_error');
            $table->timestamp('extraction_batch_submitted_at')->nullable()->after('extraction_batch_id');
        });
    }

    public function down(): void
    {
        Schema::table('contract_documents', function (Blueprint $table) {
            $table->dropColumn([
                'triage_category', 'triage_reason', 'triage_method', 'triage_model', 'triage_input_tokens',
                'triage_output_tokens', 'extraction_batch_id', 'extraction_batch_submitted_at',
            ]);
        });
    }
};
