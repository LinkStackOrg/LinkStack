<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('updater_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('target_version');
            $table->string('installed_version')->nullable();
            $table->string('channel')->default('stable');
            $table->string('status')->default('queued');
            $table->string('stage')->default('self_update');
            $table->string('failed_stage')->nullable();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->json('completed_stages')->nullable();
            $table->text('message')->nullable();
            $table->longText('error')->nullable();
            $table->string('active_key')->unique();
            $table->string('worker_token')->nullable();
            $table->timestamp('worker_expires_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('updater_runs');
    }
};
