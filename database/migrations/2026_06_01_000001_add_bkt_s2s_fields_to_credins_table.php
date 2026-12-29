<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('credins', function (Blueprint $table) {
            if (!Schema::hasColumn('credins', 'source')) {
                $table->string('source', 32)->default('credins')->index();
            }

            if (!Schema::hasColumn('credins', 'channel')) {
                $table->string('channel', 32)->nullable()->index();
            }

            if (!Schema::hasColumn('credins', 'reservation_expires_at')) {
                $table->timestamp('reservation_expires_at')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('credins', function (Blueprint $table) {
            $columns = [];

            if (Schema::hasColumn('credins', 'source')) {
                $columns[] = 'source';
            }

            if (Schema::hasColumn('credins', 'channel')) {
                $columns[] = 'channel';
            }

            if (Schema::hasColumn('credins', 'reservation_expires_at')) {
                $columns[] = 'reservation_expires_at';
            }

            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
