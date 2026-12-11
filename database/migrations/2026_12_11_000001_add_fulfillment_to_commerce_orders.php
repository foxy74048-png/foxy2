<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foxy Commerce, expedição (docs/09, seção 12): como cada pedido sai (coleta, agência, Flex, Full, Correios,
 * motoboy, retirada), prazo de despacho, etapas de separação/conferência, endereço de entrega e o envio no canal.
 * Anúncio no Full (estoque no armazém do marketplace) e o último saldo lido no canal, para a conferência.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_orders', function (Blueprint $table) {
            $table->string('shipping_method', 20)->nullable();
            $table->timestamp('ship_by')->nullable();
            $table->timestamp('picked_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->json('shipping_address')->nullable();
            $table->string('external_shipment_id', 80)->nullable();
            $table->foreignUlid('connection_id')->nullable()->constrained('commerce_channel_connections');
        });

        Schema::table('commerce_listings', function (Blueprint $table) {
            $table->string('fulfillment', 20)->nullable();
            $table->string('permalink', 255)->nullable();
        });

        Schema::table('commerce_listing_variants', function (Blueprint $table) {
            $table->integer('channel_quantity')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('commerce_listing_variants', fn (Blueprint $table) => $table->dropColumn('channel_quantity'));
        Schema::table('commerce_listings', fn (Blueprint $table) => $table->dropColumn(['fulfillment', 'permalink']));
        Schema::table('commerce_orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('connection_id'));
        Schema::table('commerce_orders', fn (Blueprint $table) => $table->dropColumn([
            'shipping_method', 'ship_by', 'picked_at', 'checked_at', 'shipping_address', 'external_shipment_id',
        ]));
    }
};
