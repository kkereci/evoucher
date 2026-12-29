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
        Schema::create('credins', function (Blueprint $table) {
            $table->id();
            $table->string('first_name', 32);
            $table->string('last_name', 32);
            $table->string('uid', 128);
            $table->string('ip', 32);
            $table->string('page', 32);
            $table->decimal('amount', 10, 2);
            $table->string('currency', 8);
            $table->string('lang', 8);
            $table->string('shopid', 32);
            $table->string('orderid', 32);
            $table->string('urldone', 255);
            $table->string('urlback', 255);
            $table->string('urlms', 255);
            $table->string('accountingmode', 8);
            $table->string('authormode', 8);
            $table->string('email', 64);
            $table->string('shopemail', 64);
            $table->string('mac', 128);
            $table->string('options', 16);
            $table->json('data')->nullable();
            $table->string('transactionid')->nullable();
            $table->string('authnumber')->nullable();
            $table->string('result')->nullable();
            $table->enum('status', ['pending', 'success', 'failed'])->default('pending');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('credins');
    }
};
