<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('village_profiles', function (Blueprint $table) {
            $table->string('image')->nullable();
        });

        Schema::table('tourism_destinations', function (Blueprint $table) {
            $table->string('image')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tourism_destinations', function (Blueprint $table) {
            $table->dropColumn('image');
        });

        Schema::table('village_profiles', function (Blueprint $table) {
            $table->dropColumn('image');
        });
    }
};
