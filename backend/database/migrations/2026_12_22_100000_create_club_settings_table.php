<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_settings', function (Blueprint $table) {
            // Sans AUTO_INCREMENT : MariaDB l'interdit dans une clause CHECK.
            $table->unsignedBigInteger('id')->primary();
            $table->string('club_name', 150);
            $table->string('address', 255)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('contact_email', 255)->nullable();
            $table->string('phone', 30)->nullable();
            $table->timestamps();
        });

        // Une seule ligne de paramètres : l'identifiant est figé à 1.
        DB::statement('ALTER TABLE club_settings ADD CONSTRAINT club_settings_single_row CHECK (id = 1)');

        DB::table('club_settings')->insert([
            'id' => 1,
            'club_name' => 'Club de tir',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('club_settings');
    }
};
