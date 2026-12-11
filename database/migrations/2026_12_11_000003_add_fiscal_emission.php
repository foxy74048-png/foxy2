<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Emissão de NF-e pelo Foxy (docs/09, seção 14) por um provedor fiscal com o certificado A1 do lojista:
 * configuração fiscal da loja, situação da nota (processando, autorizada, erro, cancelada), envio ao canal
 * e o pacote do pedido no marketplace (a nota vai pelo pacote no Mercado Livre).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_fiscal_settings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->unique()->constrained();
            $table->string('provider', 20)->default('focusnfe');
            $table->string('environment', 20)->default('homologacao');
            $table->text('token')->nullable();
            $table->string('cnpj', 14)->nullable();
            $table->string('state', 2)->nullable();
            $table->string('regime', 20)->default('simples');
            $table->string('csosn', 3)->default('102');
            $table->string('pis_cofins_cst', 2)->default('07');
            $table->string('cfop_inside', 4)->default('5102');
            $table->string('cfop_outside', 4)->default('6102');
            $table->string('nature', 60)->default('Venda de mercadoria');
            $table->boolean('send_to_channel')->default(true);
            $table->timestamps();
        });

        Schema::table('commerce_fiscal_documents', function (Blueprint $table) {
            $table->string('status', 20)->default('authorized');
            $table->string('provider_ref', 60)->nullable();
            $table->string('danfe_url', 500)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('sent_to_channel_at')->nullable();
            $table->text('channel_error')->nullable();
            $table->index(['organization_id', 'status']);
        });

        Schema::table('commerce_orders', function (Blueprint $table) {
            $table->string('external_pack_id', 80)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('commerce_orders', fn (Blueprint $table) => $table->dropColumn('external_pack_id'));
        Schema::table('commerce_fiscal_documents', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'status']);
            $table->dropColumn(['status', 'provider_ref', 'danfe_url', 'error', 'sent_to_channel_at', 'channel_error']);
        });
        Schema::dropIfExists('commerce_fiscal_settings');
    }
};
