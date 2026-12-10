<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('umkms', 'contact_phone')) {
            return;
        }

        DB::table('umkms')
            ->whereNotNull('contact_phone')
            ->where(function ($query) {
                $query->whereNull('contact_whatsapp')->orWhere('contact_whatsapp', '');
            })
            ->update(['contact_whatsapp' => DB::raw('contact_phone')]);

        Schema::table('umkms', function (Blueprint $table) {
            $table->dropColumn('contact_phone');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('umkms', 'contact_phone')) {
            return;
        }

        Schema::table('umkms', function (Blueprint $table) {
            $table->string('contact_phone', 30)->nullable();
        });

        DB::table('umkms')
            ->whereNull('contact_phone')
            ->whereNotNull('contact_whatsapp')
            ->update(['contact_phone' => DB::raw('contact_whatsapp')]);
    }
};
