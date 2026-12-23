<?php

use App\Commerce\City\SearchText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Commerce da Cidade: lojas por distância, busca pronta (sem acento) nos produtos e menu simples do lojista. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_stores', function (Blueprint $table) {
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->boolean('simple_menu')->default(false);
            $table->index(['city_status', 'latitude']);
        });
        Schema::table('commerce_products', fn (Blueprint $table) => $table->text('search_text')->nullable());

        $categories = DB::table('commerce_categories')->get(['id', 'name', 'parent_id'])->keyBy('id');
        DB::table('commerce_products')->select(['id', 'name', 'brand', 'category_id'])->chunkById(500, function ($products) use ($categories) {
            foreach ($products as $p) {
                $category = $categories->get($p->category_id);
                DB::table('commerce_products')->where('id', $p->id)->update([
                    'search_text' => SearchText::index(implode(' ', [$p->name, $p->brand, $category?->name, $categories->get($category?->parent_id)?->name])),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('commerce_products', fn (Blueprint $table) => $table->dropColumn('search_text'));
        Schema::table('commerce_stores', function (Blueprint $table) {
            $table->dropIndex(['city_status', 'latitude']);
            $table->dropColumn(['latitude', 'longitude', 'simple_menu']);
        });
    }
};
