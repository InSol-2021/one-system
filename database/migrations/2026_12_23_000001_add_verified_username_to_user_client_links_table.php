<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The name whose password the client system has confirmed. It is stored next
     * to the linked name, so that a proof never counts for another name.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('cas_user.user_client_links', 'verified_username')) {
            Schema::table('cas_user.user_client_links', function (Blueprint $table) {
                $table->string('verified_username')->nullable();
            });
        }

        // Earlier versions linked any name without a password, but wrote each
        // confirmed password to the audit log. The password they stored is no
        // proof: it stayed when another name was linked without one.
        DB::statement(<<<'SQL'
            UPDATE cas_user.user_client_links AS link
            SET verified_username = link.linked_username
            FROM cas_audit.audit_logs AS entry
            WHERE entry.event_type = 'credential_validation'
              AND entry.action = 'validation_success'
              AND entry.user_id = link.user_id
              AND entry.created_at >= link.created_at
              AND entry.details->>'username' = link.linked_username
              AND link.client_system_id = (
                  SELECT CASE WHEN COUNT(*) = 1 THEN MIN(client.id) END
                  FROM cas_admin.client_systems AS client
                  WHERE client.name = entry.details->>'client_system'
              )
            SQL);
    }

    public function down(): void
    {
        if (Schema::hasColumn('cas_user.user_client_links', 'verified_username')) {
            Schema::table('cas_user.user_client_links', function (Blueprint $table) {
                $table->dropColumn('verified_username');
            });
        }
    }
};
