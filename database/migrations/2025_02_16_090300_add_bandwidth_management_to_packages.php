<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->integer('download_speed')->after('speed_mbps')->default(10); // Mbps
            $table->integer('upload_speed')->after('download_speed')->default(5); // Mbps
            $table->bigInteger('data_cap')->after('upload_speed')->nullable(); // MB
            $table->integer('throttle_speed')->after('data_cap')->default(1); // Mbps
            $table->boolean('burst_enabled')->after('throttle_speed')->default(false);
            $table->tinyInteger('priority')->after('burst_enabled')->default(1); // 1-8, 1 being highest
            $table->dropColumn('speed_mbps'); // Remove old speed column
        });
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->integer('speed_mbps')->after('price')->default(10);
            $table->dropColumn([
                'download_speed',
                'upload_speed',
                'data_cap',
                'throttle_speed',
                'burst_enabled',
                'priority',
            ]);
        });
    }
};
