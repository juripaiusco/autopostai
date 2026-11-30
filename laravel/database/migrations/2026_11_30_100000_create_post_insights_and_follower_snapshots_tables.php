<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Insights delle piattaforme (sotto-piano F). Scritte dal worker Python
     * (task insights_get / followers_get), lette da Laravel (dashboard, post).
     *
     * post_insights: valori LIFETIME del post su un canale, sovrascritti a ogni
     * lettura. Solo il "set comune" confrontabile tra Facebook, Instagram e
     * LinkedIn; null = la piattaforma non fornisce il dato (N/D in UI, mai 0).
     * final = ultima lettura fatta (post oltre la finestra di monitoraggio).
     *
     * follower_snapshots: follower dell'account per canale, una riga al giorno.
     */
    public function up(): void
    {
        Schema::create('post_insights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 20);
            $table->unsignedBigInteger('views')->nullable();
            $table->unsignedBigInteger('reach')->nullable();
            $table->unsignedBigInteger('reactions')->nullable();
            $table->unsignedBigInteger('comments')->nullable();
            $table->unsignedBigInteger('shares')->nullable();
            $table->unsignedBigInteger('saves')->nullable();
            $table->unsignedBigInteger('clicks')->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->boolean('final')->default(false);
            $table->timestamps();

            $table->unique(['post_id', 'channel']);
            $table->index(['final', 'fetched_at']);
        });

        Schema::create('follower_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 20);
            $table->date('date');
            $table->unsignedBigInteger('followers');
            $table->timestamps();

            $table->unique(['user_id', 'channel', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follower_snapshots');
        Schema::dropIfExists('post_insights');
    }
};
