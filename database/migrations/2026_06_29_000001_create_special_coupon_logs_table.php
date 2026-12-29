<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('special_coupon_logs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('attempted_at');
            $table->unsignedBigInteger('operator_id')->nullable();
            $table->string('nid', 20);
            $table->string('serial', 32);
            $table->string('outcome', 50);
            $table->timestamps();

            $table->index(['attempted_at', 'operator_id']);
            $table->index(['serial', 'nid']);
            $table->index('outcome');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('special_coupon_logs');
    }
};
