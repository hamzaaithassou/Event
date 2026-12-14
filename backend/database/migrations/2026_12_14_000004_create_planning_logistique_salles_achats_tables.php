<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prj_planning_modeles', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('type_evenement', 100)->default('Général');
            $table->text('description')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('prj_planning_modele_taches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('modele_id')->constrained('prj_planning_modeles')->cascadeOnDelete();
            $table->string('titre');
            $table->text('description')->nullable();
            $table->integer('decalage_jours'); // e.g., -90, -45, -14, -1
            $table->unsignedInteger('duree_jours')->default(1);
            $table->enum('priorite', ['basse', 'normale', 'haute'])->default('normale');
            $table->unsignedInteger('ordre')->default(1);
            $table->timestamps();
        });

        Schema::create('prj_taches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evenement_id')->constrained('prj_evenements')->cascadeOnDelete();
            $table->foreignId('responsable_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('depend_de_tache_id')->nullable()->constrained('prj_taches')->nullOnDelete();
            $table->string('titre');
            $table->text('description')->nullable();
            $table->date('date_debut');
            $table->date('date_echeance');
            $table->unsignedInteger('duree_jours')->default(1);
            $table->enum('priorite', ['basse', 'normale', 'haute'])->default('normale');
            $table->enum('statut', ['a_faire', 'en_cours', 'terminee', 'bloquee'])->default('a_faire');
            $table->boolean('generee_par_modele')->default(false);
            $table->timestamps();

            $table->index(['evenement_id', 'statut']);
        });

        Schema::create('prj_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evenement_id')->constrained('prj_evenements')->cascadeOnDelete();
            $table->foreignId('salle_id')->nullable()->constrained('ref_salles')->nullOnDelete();
            $table->string('nom');
            $table->date('date_session');
            $table->time('heure_debut');
            $table->time('heure_fin');
            $table->enum('type_session', ['pleniere', 'atelier', 'diner', 'autre'])->default('atelier');
            $table->unsignedInteger('nb_participants_prevu')->default(0);
            $table->enum('configuration', ['theatre', 'classe', 'cocktail', 'banquet', 'atelier'])->nullable();
            $table->unsignedInteger('capacite_max')->nullable();
            $table->timestamps();

            $table->index(['salle_id', 'date_session']);
        });

        Schema::create('log_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evenement_id')->constrained('prj_evenements')->cascadeOnDelete();
            $table->foreignId('prestation_id')->constrained('ref_prestations')->restrictOnDelete();
            $table->unsignedInteger('quantite');
            $table->unsignedInteger('quantite_sortie')->default(0);
            $table->unsignedInteger('quantite_retournee')->default(0);
            $table->date('date_debut');
            $table->date('date_fin');
            $table->enum('statut', ['reserve', 'sorti', 'retourne', 'annule'])->default('reserve');
            $table->timestamps();

            $table->index(['prestation_id', 'statut', 'date_debut', 'date_fin'], 'idx_res_dispo');
        });

        Schema::create('log_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evenement_id')->constrained('prj_evenements')->cascadeOnDelete();
            $table->foreignId('prestation_id')->constrained('ref_prestations')->restrictOnDelete();
            $table->enum('type', ['casse', 'perte'])->default('casse');
            $table->unsignedInteger('quantite');
            $table->decimal('cout', 12, 2)->default(0);
            $table->text('description')->nullable();
            $table->enum('statut', ['ouvert', 'clos'])->default('ouvert');
            $table->timestamps();
        });

        Schema::create('ach_demandes', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->foreignId('evenement_id')->constrained('prj_evenements')->cascadeOnDelete();
            $table->foreignId('fournisseur_id')->constrained('ref_fournisseurs')->restrictOnDelete();
            $table->foreignId('demandeur_id')->constrained('users')->restrictOnDelete();
            $table->string('besoin');
            $table->unsignedInteger('quantite');
            $table->decimal('cout_estime', 12, 2);
            $table->enum('statut', ['brouillon', 'soumise', 'validee', 'rejetee'])->default('soumise');
            $table->text('commentaire')->nullable();
            $table->timestamps();
        });

        Schema::create('ach_commandes', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 40)->unique();
            $table->foreignId('demande_id')->nullable()->constrained('ach_demandes')->nullOnDelete();
            $table->foreignId('evenement_id')->constrained('prj_evenements')->cascadeOnDelete();
            $table->foreignId('fournisseur_id')->constrained('ref_fournisseurs')->restrictOnDelete();
            $table->foreignId('createur_id')->constrained('users')->restrictOnDelete();
            $table->string('objet');
            $table->unsignedInteger('quantite');
            $table->decimal('prix_unitaire', 12, 2);
            $table->decimal('montant_total', 12, 2);
            $table->boolean('hors_budget')->default(false);
            $table->enum('statut', ['en_attente_validation', 'validee', 'refusee', 'livree'])->default('validee');
            $table->foreignId('validateur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('date_validation')->nullable();
            $table->text('commentaire_validation')->nullable();
            $table->boolean('impute_cout_reel')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ach_commandes');
        Schema::dropIfExists('ach_demandes');
        Schema::dropIfExists('log_incidents');
        Schema::dropIfExists('log_reservations');
        Schema::dropIfExists('prj_sessions');
        Schema::dropIfExists('prj_taches');
        Schema::dropIfExists('prj_planning_modele_taches');
        Schema::dropIfExists('prj_planning_modeles');
    }
};
