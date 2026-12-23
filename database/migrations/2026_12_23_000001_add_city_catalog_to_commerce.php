<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Commerce da Cidade: a loja escolhe aparecer no catálogo público da cidade dela, junto das outras lojas locais.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_stores', function (Blueprint $table) {
            $table->string('city_status', 10)->nullable(); // null = não participa; pending, approved, refused
            $table->string('city_note', 300)->nullable(); // motivo da recusa
            $table->string('city_slug', 90)->nullable()->index(); // "sorocaba-sp"
            $table->string('city_name', 80)->nullable();
            $table->string('city_state', 2)->nullable();
            $table->string('neighborhood', 80)->nullable();
            $table->string('segment', 30)->nullable();
            $table->boolean('online_only')->default(false); // não tem (ou fechou) o ponto físico
            $table->json('same_day')->nullable(); // {until: "15:00", days: [1..7]}; null = não entrega no dia
        });
        Schema::table('commerce_stores', function (Blueprint $table) {
            // Quem vende (Decreto 7.962/2013, art. 2º): aparece no rodapé da loja.
            $table->string('legal_name', 150)->nullable();
            $table->string('legal_document', 20)->nullable();
            $table->string('legal_address', 255)->nullable();
            $table->json('opening_hours')->nullable(); // {"1": {"open": "09:00", "close": "18:00"}} (1 = segunda)
        });
        Schema::create('commerce_reviews', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained();
            $table->foreignUlid('order_id')->unique()->constrained('commerce_orders')->cascadeOnDelete();
            $table->string('author', 60);
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->text('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->string('report_reason', 300)->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'created_at']);
        });
        Schema::table('commerce_orders', function (Blueprint $table) {
            $table->string('source', 20)->nullable(); // "cidade" = o comprador veio do Commerce da Cidade
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_reviews');
        Schema::table('commerce_stores', fn (Blueprint $table) => $table->dropColumn(['legal_name', 'legal_document', 'legal_address', 'opening_hours']));
        Schema::table('commerce_orders', fn (Blueprint $table) => $table->dropColumn('source'));
        Schema::table('commerce_stores', function (Blueprint $table) {
            $table->dropIndex(['city_slug']);
            $table->dropColumn(['city_status', 'city_note', 'city_slug', 'city_name', 'city_state', 'neighborhood', 'segment', 'online_only', 'same_day']);
        });
    }
};
