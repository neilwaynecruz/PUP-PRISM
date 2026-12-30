<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('handover_logs', function (Blueprint $table): void {
            $table->unsignedBigInteger('to_user_id')->nullable()->change();

            $table->string('handover_mode', 20)->default('remote')->after('to_position_id');
            $table->string('proof_type', 32)->default('digital_signature')->after('handover_mode');
            $table->string('recipient_name')->nullable()->after('proof_type');
            $table->string('recipient_department')->nullable()->after('recipient_name');
            $table->string('recipient_position')->nullable()->after('recipient_department');
            $table->string('recipient_email')->nullable()->after('recipient_position');

            $table->timestamp('returned_at')->nullable()->after('cancelled_at');
            $table->foreignId('returned_by')->nullable()->after('returned_at')->constrained('users')->nullOnDelete();
            $table->string('return_condition', 32)->nullable()->after('returned_by');
            $table->text('return_notes')->nullable()->after('return_condition');

            $table->index(['asset_id', 'verified_at', 'returned_at'], 'handover_logs_asset_active_idx');
            $table->index('returned_at', 'handover_logs_returned_at_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('handover_logs', function (Blueprint $table): void {
            $table->dropIndex('handover_logs_asset_active_idx');
            $table->dropIndex('handover_logs_returned_at_idx');
            $table->dropConstrainedForeignId('returned_by');
            $table->dropColumn([
                'handover_mode',
                'proof_type',
                'recipient_name',
                'recipient_department',
                'recipient_position',
                'recipient_email',
                'returned_at',
                'return_condition',
                'return_notes',
            ]);
        });

        DB::table('handover_logs')->whereNull('to_user_id')->delete();

        Schema::table('handover_logs', function (Blueprint $table): void {
            $table->unsignedBigInteger('to_user_id')->nullable(false)->change();
        });
    }
};
