<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('processing_started_at')->nullable()->after('submitted_at');
            $table->timestamp('in_progress_at')->nullable()->after('processing_started_at');
            $table->timestamp('expected_start_by')->nullable()->after('in_progress_at');
            $table->timestamp('expected_complete_by')->nullable()->after('expected_start_by');
            $table->timestamp('last_synced_at')->nullable()->index()->after('expected_complete_by');
            $table->unsignedSmallInteger('sync_failures')->default(0)->after('last_synced_at');
            $table->string('sync_error', 500)->nullable()->after('sync_failures');
            $table->json('supplier_response')->nullable()->after('sync_error');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('method', 40)->nullable()->after('gateway');
            $table->decimal('fee', 14, 2)->default(0)->after('amount');
            $table->decimal('total_amount', 14, 2)->nullable()->after('fee');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['last_synced_at']);
            $table->dropColumn(['processing_started_at', 'in_progress_at', 'expected_start_by', 'expected_complete_by', 'last_synced_at', 'sync_failures', 'sync_error', 'supplier_response']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['method', 'fee', 'total_amount']);
        });
    }
};
