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
        Schema::table('member_vouchers', function (Blueprint $table): void {
            $table->string('voucher_name', 100)->nullable()->after('voucher_id');
            $table->string('voucher_type', 30)->nullable()->after('voucher_name');
            $table->unsignedInteger('voucher_discount_amount')->nullable()->after('voucher_type');
            $table->foreignId('voucher_menu_item_id')->nullable()->after('voucher_discount_amount')->constrained('menu_items')->nullOnDelete();
            $table->string('voucher_menu_item_name', 100)->nullable()->after('voucher_menu_item_id');
            $table->unsignedInteger('voucher_menu_item_price')->nullable()->after('voucher_menu_item_name');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('discount_amount')->default(0)->change();
            $table->unsignedBigInteger('point_discount_amount')->default(0)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->unsignedInteger('discount_amount')->default(0)->change();
            $table->unsignedInteger('point_discount_amount')->default(0)->change();
        });

        Schema::table('member_vouchers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('voucher_menu_item_id');
            $table->dropColumn([
                'voucher_name',
                'voucher_type',
                'voucher_discount_amount',
                'voucher_menu_item_name',
                'voucher_menu_item_price',
            ]);
        });
    }
};
