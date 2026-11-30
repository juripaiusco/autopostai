<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * followers null = lettura del giorno fallita (token scaduto, account
     * scollegato): il worker la riprova dopo un'ora invece che a ogni minuto.
     * Chi legge i dati salta le righe null.
     */
    public function up(): void
    {
        Schema::table('follower_snapshots', function (Blueprint $table) {
            $table->unsignedBigInteger('followers')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('follower_snapshots', function (Blueprint $table) {
            $table->unsignedBigInteger('followers')->nullable(false)->change();
        });
    }
};
