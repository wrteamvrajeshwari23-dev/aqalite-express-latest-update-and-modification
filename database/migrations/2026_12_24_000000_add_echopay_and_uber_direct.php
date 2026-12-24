<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('echopay_payments')) {
            Schema::create('echopay_payments', function (Blueprint $table) {
                $table->id();
                $table->string('link_id', 100)->unique();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('type', 20);                    // order | wallet | subscription
                $table->unsignedBigInteger('ref_id')->default(0); // order id or subscription plan id
                $table->decimal('amount', 12, 2);
                $table->string('status', 30)->default('PENDING')->index();
                $table->timestamp('settled_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
                $table->index(['type', 'ref_id']);
            });
        }

        if (!Schema::hasTable('uber_deliveries')) {
            Schema::create('uber_deliveries', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('order_id')->index();
                $table->unsignedBigInteger('seller_id')->index();
                $table->string('delivery_id', 100)->unique();
                $table->string('status', 30)->default('pending')->index();
                $table->integer('fee')->nullable();            // minor units (pence)
                $table->string('currency', 8)->nullable();
                $table->text('tracking_url')->nullable();
                $table->text('courier')->nullable();           // JSON: name, phone, vehicle, location
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('echopay_payments');
        Schema::dropIfExists('uber_deliveries');
    }
};
