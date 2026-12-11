<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table): void {
            $table->unsignedInteger('daily_claim_limit')->nullable()->after('quota');
        });

        Schema::table('member_vouchers', function (Blueprint $table): void {
            $table->index(['member_id', 'voucher_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('member_vouchers', function (Blueprint $table): void {
            $table->dropIndex(['member_id', 'voucher_id', 'created_at']);
        });

        Schema::table('vouchers', function (Blueprint $table): void {
            $table->dropColumn('daily_claim_limit');
        });
    }
};
