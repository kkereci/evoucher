<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $indexes = [
        'credins' => [
            'idx_credins_updated_at_orderid_transactionid' => ['updated_at', 'orderid', 'transactionid'],
            'idx_credins_orderid' => ['orderid'],
        ],
        'purchases' => [
            'idx_purchases_orderid' => ['orderid'],
        ],
        'vouchers' => [
            'idx_vouchers_is_sold' => ['is_sold'],
        ],
    ];

    public function up(): void
    {
        foreach ($this->indexes as $table => $indexes) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach ($indexes as $name => $columns) {
                if ($this->indexExists($table, $name)) {
                    continue;
                }

                Schema::table($table, function (Blueprint $table) use ($columns, $name) {
                    $table->index($columns, $name);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->indexes) as $table => $indexes) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach (array_keys($indexes) as $name) {
                if (!$this->indexExists($table, $name)) {
                    continue;
                }

                Schema::table($table, function (Blueprint $table) use ($name) {
                    $table->dropIndex($name);
                });
            }
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            return !empty(DB::select(
                'SHOW INDEX FROM `' . str_replace('`', '``', $table) . '` WHERE Key_name = ?',
                [$index]
            ));
        }

        if ($driver === 'sqlite') {
            $indexes = DB::select('PRAGMA index_list("' . str_replace('"', '""', $table) . '")');

            foreach ($indexes as $row) {
                if (($row->name ?? null) === $index) {
                    return true;
                }
            }

            return false;
        }

        return false;
    }
};
