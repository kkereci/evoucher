<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voucher_refunds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('purchase_id')->index();
            $table->unsignedBigInteger('payment_id')->index();
            $table->string('orderid')->index();
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 8);
            $table->unsignedBigInteger('admin_id');
            $table->string('bank_reference')->nullable();
            $table->text('reason');
            $table->json('vouchers');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voucher_refunds');
    }
};
