<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('document_types', function (Blueprint $table) {
            $table->enum('country', ['usa', 'eu', 'italy_greece', 'uk', 'albania'])
                ->nullable()
                ->default(null)
                ->after('value');
        });
    }

    public function down()
    {
        Schema::table('document_types', function (Blueprint $table) {
            $table->dropColumn('country');
        });
    }
};
