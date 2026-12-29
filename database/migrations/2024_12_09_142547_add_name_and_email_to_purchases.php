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
        Schema::table('purchases', function (Blueprint $table) {
            if (!Schema::hasColumn('purchases', 'name')) {
                $table->string('name')->nullable(false);
            }
            if (!Schema::hasColumn('purchases', 'surname')) {
                $table->string('surname')->nullable(false);
            }
            if (!Schema::hasColumn('purchases', 'email')) {
                $table->string('email')->nullable(false);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            //
        });
    }
};
