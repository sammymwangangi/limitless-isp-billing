<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('routers', function (Blueprint $table) {
            $table->uuid('onboarding_id')->nullable()->unique();
            $table->timestamp('connection_verified_at')->nullable();
            $table->timestamp('last_radius_seen_at')->nullable();
            $table->string('ip_address')->nullable()->change();
            $table->string('api_username')->nullable()->change();
            $table->text('api_password')->nullable()->change();
            $table->string('status')->default('pending')->change();
        });
        DB::table('routers')->orderBy('id')->each(function ($router) {
            DB::table('routers')->where('id', $router->id)->update([
                'onboarding_id' => (string) Str::uuid(),
                'api_password' => filled($router->api_password) ? Crypt::encryptString($router->api_password) : null,
                'status' => 'pending',
            ]);
        });
    }

    public function down(): void
    {
        // Do not decrypt stored credentials on rollback.
        Schema::table('routers', fn (Blueprint $table) => $table->dropColumn(['onboarding_id', 'connection_verified_at', 'last_radius_seen_at']));
    }
};
