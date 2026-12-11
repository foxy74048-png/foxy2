<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anúncios que o lojista já tinha no canal e que não se ligaram sozinhos (SKU que o Foxy não conhece):
 * ficam aqui até ele ligar a um produto, criar o produto a partir do anúncio ou ignorar (docs/09, seção 14).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_listing_imports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained();
            $table->foreignUlid('connection_id')->constrained('commerce_channel_connections');
            $table->string('external_id', 80);
            $table->string('title');
            $table->unsignedInteger('price_cents')->default(0);
            $table->string('channel_status', 20);
            $table->string('fulfillment', 20)->nullable();
            $table->string('permalink', 255)->nullable();
            $table->string('category', 80)->nullable();
            $table->json('variations');
            $table->string('state', 20)->default('pending');
            $table->timestamps();
            $table->unique(['connection_id', 'external_id']);
            $table->index(['organization_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_listing_imports');
    }
};
