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
        $uniqueColumns = ['invitation_generation_run_id', 'guest_id'];

        if (Schema::hasTable('generated_invitations')) {
            if (! Schema::hasIndex('generated_invitations', $uniqueColumns, 'unique')) {
                Schema::table('generated_invitations', function (Blueprint $table) use ($uniqueColumns) {
                    $table->unique($uniqueColumns, 'gen_inv_run_guest_unique');
                });
            }

            return;
        }

        Schema::create('generated_invitations', function (Blueprint $table) use ($uniqueColumns) {
            $table->id();
            $table->foreignId('invitation_generation_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guest_id')->constrained()->cascadeOnDelete();
            $table->uuid('guest_uuid');
            $table->string('status', 20)->index();
            $table->string('file_path')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->unique($uniqueColumns, 'gen_inv_run_guest_unique');
            $table->index(['invitation_generation_run_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('generated_invitations');
    }
};
