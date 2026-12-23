<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Commerce da Cidade: o que o morador procura e não achou (não pertence a nenhuma loja). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_city_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('city_slug', 90);
            $table->text('item'); // um produto ou uma lista (até 1000 letras)
            $table->string('segment', 30)->nullable();
            $table->string('neighborhood', 80)->nullable();
            $table->string('name', 120);
            $table->string('whatsapp', 20);
            $table->json('answered_by')->nullable(); // lojas que chamaram a pessoa
            $table->timestamp('accepted_terms_at');
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->index(['city_slug', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_city_requests');
    }
};
