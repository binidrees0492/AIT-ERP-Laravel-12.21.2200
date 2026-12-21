<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ord_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('ord_orders', 'is_revised')) {
                $table->boolean('is_revised')->default(false)->index()->after('order_status');
            }
            if (!Schema::hasColumn('ord_orders', 'revision_of')) {
                $table->string('revision_of', 50)->nullable()->after('is_revised');
            }
        });

        // Backfill existing orders that look like revisions (e.g. -01, -02, -R1)
        $orders = DB::table('ord_orders')->select('pk_order_number')->get();
        foreach ($orders as $o) {
            $num = (string)$o->pk_order_number;
            if (preg_match('/^(.+)-(\d+)$/', $num, $m) && (int)$m[2] > 0) {
                $base = $m[1];
                $prev = DB::table('ord_orders')
                    ->where('pk_order_number', 'like', $base . '-%')
                    ->where('pk_order_number', '!=', $num)
                    ->orderBy('pk_order_number', 'asc')
                    ->value('pk_order_number');
                DB::table('ord_orders')->where('pk_order_number', $num)->update([
                    'is_revised' => 1,
                    'revision_of' => $prev,
                ]);
            } elseif (preg_match('/^(.+)-R\d+$/i', $num, $m)) {
                DB::table('ord_orders')->where('pk_order_number', $num)->update([
                    'is_revised' => 1,
                    'revision_of' => $m[1],
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('ord_orders', function (Blueprint $table) {
            if (Schema::hasColumn('ord_orders', 'revision_of')) {
                $table->dropColumn('revision_of');
            }
            if (Schema::hasColumn('ord_orders', 'is_revised')) {
                $table->dropColumn('is_revised');
            }
        });
    }
};
