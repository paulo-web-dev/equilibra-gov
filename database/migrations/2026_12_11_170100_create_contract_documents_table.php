<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Uploaded files of a contract. The file lives on the private disk under the
| tenant's own folder; the SHA-256 of the content blocks duplicates inside a
| tenant (the same file in another tenant is a different document).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contract_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('contract_id')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 30);                     // DocumentType
            $table->string('original_name');
            $table->string('disk', 30);
            $table->string('path');
            $table->unsignedBigInteger('size');
            $table->string('mime_type', 100);
            $table->char('sha256', 64);
            $table->string('extraction_status', 20);        // ExtractionStatus
            $table->text('extraction_error')->nullable();
            $table->string('extraction_model', 100)->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedInteger('cache_read_tokens')->nullable();
            $table->unsignedInteger('cache_creation_tokens')->nullable();
            $table->timestamp('extracted_at')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'contract_id'])
                ->references(['tenant_id', 'id'])->on('contracts')
                ->restrictOnDelete();

            $table->unique(['tenant_id', 'sha256']);
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'contract_id']);
            $table->index(['tenant_id', 'extraction_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_documents');
    }
};
