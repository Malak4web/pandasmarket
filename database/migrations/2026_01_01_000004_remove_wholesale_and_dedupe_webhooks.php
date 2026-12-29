<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Permanently deactivate/remove "تاجر جملة" (Taager Wholesale) categories & any products under them
        $wholesaleIds = DB::table('categories')
            ->whereIn('taager_id', ['11', '135', '475'])
            ->orWhereIn('taager_parent_id', ['11', '135', '475'])
            ->orWhere('name', 'like', '%تاجر جملة%')
            ->orWhere('name', 'like', '%تاجر جمله%')
            ->pluck('id')
            ->all();

        if (!empty($wholesaleIds)) {
            $childIds = DB::table('categories')
                ->whereIn('parent_id', $wholesaleIds)
                ->pluck('id')
                ->all();

            $allIds = array_values(array_unique(array_merge($wholesaleIds, $childIds)));

            DB::table('products')
                ->whereIn('category_id', $allIds)
                ->update(['is_active' => false]);

            DB::table('categories')
                ->whereIn('id', $allIds)
                ->update(['is_active' => false]);
        }

        // 2. Deduplicate WooCommerce webhooks (keep only the newest per topic + delivery_url)
        $webhooks = DB::table('wc_webhooks')
            ->orderByDesc('id')
            ->get(['id', 'topic', 'delivery_url']);

        $seen = [];
        $duplicateIds = [];
        foreach ($webhooks as $wh) {
            $key = $wh->topic . '|' . $wh->delivery_url;
            if (isset($seen[$key])) {
                $duplicateIds[] = $wh->id;
            } else {
                $seen[$key] = true;
            }
        }

        if (!empty($duplicateIds)) {
            DB::table('wc_webhooks')->whereIn('id', $duplicateIds)->delete();
        }
    }

    public function down(): void
    {
        // Irreversible data cleanup
    }
};
