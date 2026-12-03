<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "Remember me" needs a remember_token column so the session can survive
     * a browser restart and be revoked on logout.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('cas_user.users', 'remember_token')) {
            Schema::table('cas_user.users', function (Blueprint $table) {
                $table->rememberToken();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cas_user.users', 'remember_token')) {
            Schema::table('cas_user.users', function (Blueprint $table) {
                $table->dropColumn('remember_token');
            });
        }
    }
};
