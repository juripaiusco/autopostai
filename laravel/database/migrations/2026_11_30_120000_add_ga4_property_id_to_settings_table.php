<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Proprietà Google Analytics 4 del sito WordPress dell'account: il worker
     * (insights_get) ne legge visite e utenti unici per articolo tramite il
     * service account FaPer3, che il cliente aggiunge come Visualizzatore.
     */
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->string('ga4_property_id', 32)->nullable()->after('wordpress_cat_id');
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn('ga4_property_id');
        });
    }
};
