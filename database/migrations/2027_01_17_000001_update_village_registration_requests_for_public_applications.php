<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('village_registration_requests', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->string('requester_name')->nullable();
            $table->string('requester_email')->nullable()->index();
            $table->string('requester_phone', 30)->nullable();
            $table->string('representative_position', 100)->nullable();
            $table->text('maps_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('village_registration_requests', function (Blueprint $table) {
            $table->dropIndex(['requester_email']);
            $table->dropColumn([
                'requester_name',
                'requester_email',
                'requester_phone',
                'representative_position',
                'maps_url',
            ]);
        });
    }
};
