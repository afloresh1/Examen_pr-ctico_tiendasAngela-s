<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $path = base_path('database/schema/angela.sql');
        if (!is_file($path)) {
            $path = dirname(base_path()).'/database/angela.sql';
        }
        $sql = file_get_contents($path);
        foreach (explode(';', $sql) as $statement) {
            if (trim($statement) !== '') {
                DB::unprepared($statement);
            }
        }
    }

    public function down(): void
    {
        foreach (['cache_locks','cache','sessions','audit_log','fiscal_documents','sequences','stock_movements',
            'sale_items','sales','customers','cash_entries','cash_sessions','payment_methods','transfers','stock',
            'product_providers','products','attributes','providers','settings','user_locations','users','roles','locations'] as $table) {
            DB::statement("DROP TABLE IF EXISTS `{$table}`");
        }
    }
};
