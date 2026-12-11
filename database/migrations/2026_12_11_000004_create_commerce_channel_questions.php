<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perguntas dos compradores nos anúncios dos marketplaces, respondidas pelo Foxy (docs/09, seção 14).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_channel_questions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained();
            $table->foreignUlid('connection_id')->constrained('commerce_channel_connections');
            $table->foreignUlid('listing_id')->nullable()->constrained('commerce_listings')->nullOnDelete();
            $table->string('external_id', 80);
            $table->string('external_item_id', 80)->nullable();
            $table->text('text');
            $table->string('status', 20)->default('open');
            $table->timestamp('asked_at')->nullable();
            $table->text('answer')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('error')->nullable();
            $table->timestamps();
            $table->unique(['connection_id', 'external_id']);
            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_channel_questions');
    }
};
