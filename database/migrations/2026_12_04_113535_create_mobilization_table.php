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
        // Profile row for users with the "mobilizers" role (location lives on user_profiles).
        Schema::create('mobilizers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained()->cascadeOnUpdate()->cascadeOnDelete();
            // The coordinator who manages this mobilizer (usually whoever registered them).
            $table->foreignUuid('supervisor_id')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            // Personal quota: how many supporters this mobilizer is expected to bring in.
            $table->unsignedInteger('target')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('campaign_activities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->string('type', 40);
            $table->string('status', 20)->default('planned');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->string('venue')->nullable();

            // Where it happens; the lowest level given completes the chain (NormalizeLocationObserver).
            $table->foreignUuid('state_id')->nullable()->constrained()->cascadeOnUpdate()->nullOnDelete();
            $table->foreignUuid('zone_id')->nullable()->constrained()->cascadeOnUpdate()->nullOnDelete();
            $table->foreignUuid('lga_id')->nullable()->constrained()->cascadeOnUpdate()->nullOnDelete();
            $table->foreignUuid('ward_id')->nullable()->constrained()->cascadeOnUpdate()->nullOnDelete();
            $table->foreignUuid('pu_id')->nullable()->constrained()->cascadeOnUpdate()->nullOnDelete();

            $table->unsignedInteger('expected_attendance')->nullable();
            $table->unsignedInteger('actual_attendance')->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('organizer_id')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps();

            $table->index(['state_id', 'starts_at']);
            $table->index(['lga_id', 'starts_at']);
            $table->index(['ward_id', 'starts_at']);
        });

        // One row = one supporter (individual) or one group pledge with a headcount.
        Schema::create('mobilization_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('mobilizer_id')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignUuid('activity_id')->nullable()->constrained('campaign_activities')->cascadeOnUpdate()->nullOnDelete();

            $table->foreignUuid('state_id')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignUuid('zone_id')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignUuid('lga_id')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignUuid('ward_id')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignUuid('pu_id')->constrained()->cascadeOnUpdate()->cascadeOnDelete();

            $table->string('kind', 20)->default('individual');
            $table->string('full_name')->nullable();
            // Digits only, local format (0803...). Unique so the same person cannot be counted twice.
            $table->string('phone', 20)->nullable()->unique();
            $table->string('gender', 10)->nullable();
            $table->string('age_group', 10)->nullable();
            $table->boolean('has_pvc')->nullable(); // null = not asked
            $table->unsignedInteger('headcount')->default(1);

            $table->string('status', 20)->default('pledged');
            $table->foreignUuid('verified_by')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['pu_id', 'status']);
            $table->index(['ward_id', 'status']);
            $table->index(['lga_id', 'status']);
            $table->index(['mobilizer_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mobilization_records');
        Schema::dropIfExists('campaign_activities');
        Schema::dropIfExists('mobilizers');
    }
};
