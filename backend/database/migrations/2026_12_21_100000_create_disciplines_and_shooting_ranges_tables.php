<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disciplines', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique('disciplines_uuid_unique');
            $table->string('name', 120)->unique('disciplines_name_unique');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active', 'disciplines_is_active_index');
        });

        Schema::create('shooting_ranges', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique('shooting_ranges_uuid_unique');
            $table->string('name', 150);
            $table->string('address', 255);
            $table->string('postal_code', 20);
            $table->string('city', 120);
            $table->text('additional_info')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['name', 'postal_code', 'city'], 'shooting_ranges_identity_unique');
            $table->index('is_active', 'shooting_ranges_is_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shooting_ranges');
        Schema::dropIfExists('disciplines');
    }
};
