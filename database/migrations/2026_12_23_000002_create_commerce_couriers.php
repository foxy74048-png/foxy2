<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Commerce da Cidade: quem entrega e faz frete na cidade (não pertence a nenhuma loja). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_couriers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('city_slug', 90);
            $table->string('kind', 20); // autonomo, empresa
            $table->string('name', 120);
            $table->string('document', 20); // só letras e números
            $table->string('whatsapp', 20);
            $table->json('vehicles');
            $table->string('areas', 300)->nullable();
            $table->string('price_note', 300)->nullable();
            $table->string('hours_note', 200)->nullable();
            $table->boolean('public')->default(false); // aparece também para moradores que precisam de frete
            $table->boolean('paused')->default(false);
            $table->string('status', 10)->default('pending'); // pending, approved, refused
            $table->string('note', 300)->nullable();
            $table->timestamp('accepted_terms_at');
            $table->timestamps();
            $table->unique(['city_slug', 'document']);
            $table->index(['city_slug', 'status']);
        });
        Schema::table('commerce_orders', function (Blueprint $table) {
            $table->ulid('courier_id')->nullable();
            $table->string('courier_name', 120)->nullable(); // fica no pedido mesmo se o entregador sair
        });
    }

    public function down(): void
    {
        Schema::table('commerce_orders', fn (Blueprint $table) => $table->dropColumn(['courier_id', 'courier_name']));
        Schema::dropIfExists('commerce_couriers');
    }
};
