<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Provider identification
            $table->string('auth_provider')->nullable()->after('email'); // Which provider they used to authenticate
            $table->string('auth_protocol')->nullable()->after('auth_provider'); // Protocol used (oauth2, oidc, saml)
            
            // Provider-specific user IDs
            $table->string('google_id')->nullable()->unique()->after('auth_protocol');
            $table->string('github_id')->nullable()->unique()->after('google_id');
            $table->string('microsoft_id')->nullable()->unique()->after('github_id');
            $table->string('azure_object_id')->nullable()->unique()->after('microsoft_id');
            $table->string('zitadel_user_id')->nullable()->unique()->after('azure_object_id');
            $table->string('auth0_user_id')->nullable()->unique()->after('zitadel_user_id');
            $table->string('okta_user_id')->nullable()->unique()->after('auth0_user_id');
            $table->string('keycloak_user_id')->nullable()->unique()->after('okta_user_id');
            
            // SAML-specific fields
            $table->string('saml_name_id')->nullable()->after('keycloak_user_id');
            $table->string('saml_session_index')->nullable()->after('saml_name_id');
            
            // Provider metadata
            $table->json('provider_metadata')->nullable()->after('saml_session_index'); // Store additional provider-specific data
            $table->string('avatar_url')->nullable()->after('provider_metadata');
            
            // Authentication timestamps
            $table->timestamp('first_authenticated_at')->nullable()->after('avatar_url');
            $table->timestamp('last_authenticated_at')->nullable()->after('first_authenticated_at');
            $table->string('last_auth_provider')->nullable()->after('last_authenticated_at');
            
            // Token management
            $table->text('access_token')->nullable()->after('last_auth_provider');
            $table->text('refresh_token')->nullable()->after('access_token');
            $table->timestamp('token_expires_at')->nullable()->after('refresh_token');
            $table->text('id_token')->nullable()->after('token_expires_at'); // For OIDC
            
            // Account linking
            $table->boolean('is_linked_account')->default(false)->after('id_token');
            $table->unsignedBigInteger('primary_user_id')->nullable()->after('is_linked_account');
            
            // Add indexes for performance
            $table->index(['auth_provider', 'created_at']);
            $table->index(['last_authenticated_at']);
            $table->index(['primary_user_id']);
            
            // Foreign key constraint for account linking
            $table->foreign('primary_user_id')->references('id')->on('users')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Drop foreign key first
            $table->dropForeign(['primary_user_id']);
            
            // Drop indexes
            $table->dropIndex(['auth_provider', 'created_at']);
            $table->dropIndex(['last_authenticated_at']);
            $table->dropIndex(['primary_user_id']);
            
            // Drop columns in reverse order
            $table->dropColumn([
                'primary_user_id',
                'is_linked_account',
                'id_token',
                'token_expires_at',
                'refresh_token',
                'access_token',
                'last_auth_provider',
                'last_authenticated_at',
                'first_authenticated_at',
                'avatar_url',
                'provider_metadata',
                'saml_session_index',
                'saml_name_id',
                'keycloak_user_id',
                'okta_user_id',
                'auth0_user_id',
                'zitadel_user_id',
                'azure_object_id',
                'microsoft_id',
                'github_id',
                'google_id',
                'auth_protocol',
                'auth_provider',
            ]);
        });
    }
};