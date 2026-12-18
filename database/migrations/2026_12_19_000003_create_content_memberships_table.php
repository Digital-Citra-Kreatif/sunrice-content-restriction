<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A time-limited grant of a site role to an account, for restricted content (Membership). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_memberships', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->string('role');
            $table->unsignedBigInteger('role_id');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['account_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_memberships');
    }
};
