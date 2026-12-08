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
        Schema::create('invitation_generation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_invitation_design_id')->constrained()->cascadeOnDelete();
            $table->string('template_path');
            $table->unsignedInteger('template_width');
            $table->unsignedInteger('template_height');
            $table->json('configuration');
            $table->string('batch_id')->nullable()->unique();
            $table->string('status', 20)->index();
            $table->unsignedInteger('total_guests')->default(0);
            $table->unsignedInteger('completed_guests')->default(0);
            $table->unsignedInteger('failed_guests')->default(0);
            $table->string('zip_path')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('finalization_started_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invitation_generation_runs');
    }
};
