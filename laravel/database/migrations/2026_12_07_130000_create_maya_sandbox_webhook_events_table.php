<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('maya_attempts')->create('maya_sandbox_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->char('event_key', 64)->unique();
            $table->unsignedBigInteger('attempt_id');
            $table->string('provider_status', 40);
            $table->string('reconciled_status', 40);
            $table->timestamp('created_at');
            $table->index('attempt_id');
        });
    }

    public function down(): void
    {
        Schema::connection('maya_attempts')->dropIfExists('maya_sandbox_webhook_events');
    }
};
