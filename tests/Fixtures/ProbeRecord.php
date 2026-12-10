<?php

namespace Tests\Fixtures;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Minimal tenant-owned model used to prove the tenancy mechanism without
 * depending on any real business table.
 */
class ProbeRecord extends Model
{
    use BelongsToTenant;

    protected $table = 'probe_records';

    protected $fillable = ['title', 'tenant_id'];

    public static function createTable(): void
    {
        Schema::create('probe_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->timestamps();
        });
    }
}
