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
        Schema::create('newsletter_campaign_runs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('run_uuid')->unique();
            $table->string('campaign_title', 150);
            $table->string('campaign_template', 32);
            $table->string('status', 40)->index();
            $table->date('reserved_date')->index();
            $table->unsignedInteger('queued_recipients');
            $table->unsignedInteger('processed_recipients')->default(0);
            $table->unsignedInteger('sent_recipients')->default(0);
            $table->unsignedInteger('failed_recipients')->default(0);
            $table->unsignedInteger('batch_count')->default(0);
            $table->unsignedInteger('processed_batches')->default(0);
            $table->string('halted_reason', 255)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('newsletter_campaign_runs');
    }
};
