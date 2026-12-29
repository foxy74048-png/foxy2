<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Devolução de pedido: o que voltou, quanto devolver e a situação do pedido de desistência do comprador. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_order_returns', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained();
            $table->foreignUlid('order_id')->constrained('commerce_orders');
            $table->string('status', 12); // requested, done, refused, undone
            $table->string('origin', 10); // buyer, store
            $table->string('kind', 20);
            $table->text('reason')->nullable();
            $table->text('pix_key')->nullable(); // criptografada
            $table->json('items')->nullable();
            $table->unsignedBigInteger('goods_cents')->default(0);
            $table->unsignedBigInteger('shipping_cents')->default(0);
            $table->unsignedBigInteger('refund_cents')->default(0);
            $table->unsignedBigInteger('receivable_cents')->default(0); // parte abatida do crediário
            $table->foreignUlid('payable_id')->nullable()->constrained('commerce_payables');
            $table->text('answer')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->string('created_by', 30)->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'status', 'done_at']);
            $table->index(['order_id', 'status']);
        });
        Schema::table('commerce_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('returned_cents')->default(0);
            $table->unsignedBigInteger('returned_cost_cents')->default(0);
        });
        Schema::table('commerce_order_items', fn (Blueprint $table) => $table->unsignedInteger('returned_quantity')->default(0));
    }

    public function down(): void
    {
        Schema::table('commerce_order_items', fn (Blueprint $table) => $table->dropColumn('returned_quantity'));
        Schema::table('commerce_orders', fn (Blueprint $table) => $table->dropColumn(['returned_cents', 'returned_cost_cents']));
        Schema::dropIfExists('commerce_order_returns');
    }
};
