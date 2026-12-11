<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->unique()->constrained('photobooth_sessions')->cascadeOnDelete();
            $table->string('order_id', 100)->unique();
            $table->string('transaction_id', 100)->nullable();
            $table->unsignedBigInteger('amount');
            $table->string('currency', 10)->default('IDR');
            $table->string('status', 20)->default('pending')->index();
            $table->string('snap_token', 255)->nullable();
            $table->text('snap_redirect_url')->nullable();
            $table->json('payment_type_metadata')->nullable();
            $table->string('signature_key', 255)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('pricing_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('price');
            $table->boolean('is_enabled')->default(true);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pricing_history');
        Schema::dropIfExists('payment_transactions');
    }
};
