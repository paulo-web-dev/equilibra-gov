<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| One row per field of a contract draft: the AI's answer (kept unchanged, with
| confidence and the literal excerpt + page that supports it) and the current
| value after human review. Every change goes to extracted_field_revisions.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('extracted_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('contract_id');
            $table->unsignedBigInteger('contract_document_id')->nullable();
            $table->string('field', 50);
            // What the AI returned (immutable after extraction).
            $table->text('ai_value')->nullable();          // normalized
            $table->text('ai_raw_value')->nullable();      // as written by the model
            $table->string('ai_confidence', 10)->nullable();
            $table->text('ai_excerpt')->nullable();
            $table->unsignedInteger('ai_page')->nullable();
            $table->text('ai_reason')->nullable();         // why null / how derived
            // Working value.
            $table->text('value')->nullable();
            $table->boolean('corrected')->default(false);
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign(['tenant_id', 'contract_id'])
                ->references(['tenant_id', 'id'])->on('contracts')
                ->cascadeOnDelete();
            // Composite key with tenant_id (NOT NULL): SET NULL is impossible in MySQL/MariaDB
            // (and would null tenant_id in PostgreSQL). Documents are never deleted.
            $table->foreign(['tenant_id', 'contract_document_id'])
                ->references(['tenant_id', 'id'])->on('contract_documents')
                ->restrictOnDelete();

            $table->unique(['tenant_id', 'contract_id', 'field']);
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('extracted_field_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('extracted_field_id');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('previous_value')->nullable();
            $table->text('new_value')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->foreign(['tenant_id', 'extracted_field_id'])
                ->references(['tenant_id', 'id'])->on('extracted_fields')
                ->cascadeOnDelete();
            $table->index(['tenant_id', 'extracted_field_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extracted_field_revisions');
        Schema::dropIfExists('extracted_fields');
    }
};
