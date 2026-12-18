<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Aggregated daily paywall counts (Settings → Restricted content → Paywall analytics): no visitor, identifier or URL. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_paywall_days', function (Blueprint $table): void {
            $table->id();
            $table->date('day')->unique();
            $table->unsignedInteger('impressions')->default(0);
            $table->unsignedInteger('signins')->default(0);
            $table->unsignedInteger('registrations')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_paywall_days');
    }
};
