<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** LGPD: cliente que pediu para apagar os dados (a venda fica, sem identificar a pessoa). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_customers', fn (Blueprint $table) => $table->timestamp('erased_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('commerce_customers', fn (Blueprint $table) => $table->dropColumn('erased_at'));
    }
};
