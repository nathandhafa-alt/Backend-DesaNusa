<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('umkms', function (Blueprint $table) {
            $table->foreignId('owner_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('umkms')->whereNull('owner_id')->exists()) {
            throw new \LogicException('Cannot require UMKM owners while ownerless UMKM records exist.');
        }

        Schema::table('umkms', function (Blueprint $table) {
            $table->foreignId('owner_id')->nullable(false)->change();
        });
    }
};
