<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Password reset tokens used by ForgotPasswordController. The table was
     * referenced in code but never created, so every reset request failed.
     */
    public function up(): void
    {
        if (Schema::hasTable('cas_admin.password_resets')) {
            return;
        }

        Schema::create('cas_admin.password_resets', function (Blueprint $table) {
            $table->id();
            $table->string('email')->index();
            $table->string('token');
            $table->timestamp('expires_at')->index();
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cas_admin.password_resets');
    }
};
