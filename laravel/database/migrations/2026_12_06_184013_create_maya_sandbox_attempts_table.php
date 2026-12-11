<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::connection('maya_attempts')->create('maya_sandbox_attempts', function (Blueprint $table): void {
            $table->id();
            $table->string('request_reference_number', 36)->unique();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('assessment_id');
            $table->unsignedBigInteger('group_id');
            $table->unsignedBigInteger('petition_id');
            $table->unsignedBigInteger('assessment_revision');
            $table->unsignedBigInteger('amount_cents');
            $table->char('currency', 3)->default('PHP');
            $table->string('status', 32)->default('creating');
            $table->string('checkout_id', 100)->nullable()->unique();
            $table->text('checkout_url')->nullable();
            $table->string('provider_status', 40)->nullable();
            $table->string('provider_transaction_id', 191)->nullable()->unique();
            $table->string('payment_method', 80)->nullable();
            $table->string('error_code', 40)->nullable();
            $table->string('active_key', 80)->nullable()->unique();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'assessment_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('maya_attempts')->dropIfExists('maya_sandbox_attempts');
    }
};
