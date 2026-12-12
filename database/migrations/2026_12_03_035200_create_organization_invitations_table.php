<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_invitations', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();

            $table->foreignId('organization_id')
                ->constrained('organizations')
                ->restrictOnDelete();

            $table->string('email', 254);

            $table->char('token_hash', 64)
                ->charset('ascii')
                ->collation('ascii_bin');

            $table->unsignedBigInteger('invited_by_membership_id');
            $table->unsignedBigInteger('accepted_by_membership_id')->nullable();

            $table->string('status', 24)->default('pending');

            $table->dateTime('expires_at', 6);
            $table->dateTime('accepted_at', 6)->nullable();
            $table->dateTime('revoked_at', 6)->nullable();

            $table->string('pending_email', 254)
                ->nullable()
                ->storedAs("CASE WHEN status = 'pending' THEN email ELSE NULL END");

            $table->timestamps(6);

            $table->foreign(
                ['organization_id', 'invited_by_membership_id'],
                'org_invitations_inviter_membership_fk'
            )
                ->references(['organization_id', 'id'])
                ->on('organization_memberships')
                ->restrictOnDelete();

            $table->foreign(
                ['organization_id', 'accepted_by_membership_id'],
                'org_invitations_accepter_membership_fk'
            )
                ->references(['organization_id', 'id'])
                ->on('organization_memberships')
                ->restrictOnDelete();

            $table->unique(
                'token_hash',
                'org_invitations_token_hash_unique'
            );

            $table->unique(
                ['organization_id', 'id'],
                'org_invitations_org_id_unique'
            );

            $table->unique(
                ['organization_id', 'pending_email'],
                'org_invitations_org_pending_email_unique'
            );

            $table->index(
                ['organization_id', 'email', 'status', 'expires_at'],
                'org_invitations_org_email_status_exp_idx'
            );

            $table->index(
                ['organization_id', 'invited_by_membership_id'],
                'org_invitations_inviter_idx'
            );

            $table->index(
                ['organization_id', 'accepted_by_membership_id'],
                'org_invitations_accepter_idx'
            );
        });

        DB::statement(
            "ALTER TABLE `organization_invitations`
             ADD CONSTRAINT `org_invitations_status_check`
             CHECK (`status` IN ('pending', 'accepted', 'revoked', 'expired'))"
        );

        DB::statement(
            "ALTER TABLE `organization_invitations`
             ADD CONSTRAINT `org_invitations_lifecycle_check`
             CHECK (
                 (`status` = 'pending'
                     AND `accepted_by_membership_id` IS NULL
                     AND `accepted_at` IS NULL
                     AND `revoked_at` IS NULL)
                 OR
                 (`status` = 'accepted'
                     AND `accepted_by_membership_id` IS NOT NULL
                     AND `accepted_at` IS NOT NULL
                     AND `revoked_at` IS NULL)
                 OR
                 (`status` = 'revoked'
                     AND `accepted_by_membership_id` IS NULL
                     AND `accepted_at` IS NULL
                     AND `revoked_at` IS NOT NULL)
                 OR
                 (`status` = 'expired'
                     AND `accepted_by_membership_id` IS NULL
                     AND `accepted_at` IS NULL
                     AND `revoked_at` IS NULL)
             )"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_invitations');
    }
};
