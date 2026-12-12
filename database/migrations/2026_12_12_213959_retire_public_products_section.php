<?php

use App\Enums\ContentStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Products were merged into the portfolio: the public pages now redirect to it, so the menu entries, the home
     * section and the published products are taken out of the public site. The product records are kept as drafts.
     */
    public function up(): void
    {
        DB::table('menu_items')
            ->where('route_name', 'products.index')
            ->orWhere('linkable_type', 'like', '%Product')
            ->delete();

        DB::table('page_sections')->where('type', 'products')->delete();

        DB::table('products')->where('status', ContentStatus::Published->value)->update(['status' => ContentStatus::Draft->value]);
    }
};
