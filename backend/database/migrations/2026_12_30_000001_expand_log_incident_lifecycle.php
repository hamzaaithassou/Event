<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('log_incidents', function (Blueprint $table): void {
            $table->string('statut', 32)->default('ouvert')->change();
        });

        DB::table('log_incidents')
            ->where('statut', 'clos')
            ->where('type', 'casse')
            ->update(['statut' => 'repare']);

        DB::table('log_incidents')
            ->where('statut', 'clos')
            ->where('type', 'perte')
            ->update(['statut' => 'perdu']);
    }

    public function down(): void
    {
        DB::table('log_incidents')
            ->whereIn('statut', ['en_reparation', 'repare', 'perdu'])
            ->update(['statut' => 'clos']);

        Schema::table('log_incidents', function (Blueprint $table): void {
            $table->enum('statut', ['ouvert', 'clos'])->default('ouvert')->change();
        });
    }
};
