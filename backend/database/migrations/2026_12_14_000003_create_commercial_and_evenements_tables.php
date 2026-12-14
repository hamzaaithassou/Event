<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_parametres', function (Blueprint $table) {
            $table->id();
            $table->string('cle', 80)->unique();
            $table->string('valeur');
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('prj_evenements', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->string('nom');
            $table->string('type_evenement', 100)->default('Conférence');
            $table->foreignId('client_id')->constrained('ref_clients')->restrictOnDelete();
            $table->foreignId('lieu_id')->nullable()->constrained('ref_lieux')->nullOnDelete();
            $table->foreignId('responsable_id')->constrained('users')->restrictOnDelete();
            $table->date('date_montage');
            $table->date('date_debut');
            $table->date('date_fin');
            $table->date('date_demontage');
            $table->decimal('budget_prevu', 12, 2)->default(0);
            $table->decimal('cout_reel', 12, 2)->default(0);
            $table->enum('statut', ['a_preparer', 'en_preparation', 'pret', 'cloture', 'annule'])->default('a_preparer');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['statut', 'date_debut']);
        });

        Schema::create('com_devis', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 40)->unique();
            $table->string('intitule');
            $table->string('type_evenement', 100)->default('Événement');
            $table->foreignId('client_id')->constrained('ref_clients')->restrictOnDelete();
            $table->foreignId('lieu_id')->nullable()->constrained('ref_lieux')->nullOnDelete();
            $table->foreignId('commercial_id')->constrained('users')->restrictOnDelete();
            $table->date('date_creation');
            $table->date('date_validite');
            $table->date('date_debut_souhaitee')->nullable();
            $table->date('date_fin_souhaitee')->nullable();
            $table->enum('statut', [
                'brouillon',
                'en_attente_validation',
                'pret_a_envoyer',
                'envoye',
                'accepte',
                'refuse',
                'expire',
                'converti',
            ])->default('brouillon');
            $table->unsignedBigInteger('version_courante_id')->nullable();
            $table->decimal('taux_tva', 5, 2)->default(20.00);
            $table->decimal('total_ht', 12, 2)->default(0);
            $table->decimal('total_tva', 12, 2)->default(0);
            $table->decimal('total_ttc', 12, 2)->default(0);
            $table->decimal('cout_estime', 12, 2)->default(0);
            $table->decimal('marge', 12, 2)->default(0);
            $table->decimal('taux_marge', 6, 2)->default(0);
            $table->text('conditions_paiement')->nullable();
            $table->foreignId('evenement_id')->nullable()->constrained('prj_evenements')->nullOnDelete();
            $table->timestamp('date_envoi')->nullable();
            $table->timestamps();

            $table->index(['statut', 'client_id']);
        });

        Schema::create('com_devis_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('devis_id')->constrained('com_devis')->cascadeOnDelete();
            $table->unsignedInteger('numero_version');
            $table->foreignId('auteur_id')->constrained('users')->restrictOnDelete();
            $table->string('motif')->nullable();
            $table->string('statut_version', 40)->default('brouillon');
            $table->decimal('remise_globale_valeur', 12, 2)->default(0);
            $table->enum('remise_globale_type', ['pourcentage', 'montant'])->default('pourcentage');
            $table->decimal('total_ht', 12, 2)->default(0);
            $table->decimal('total_tva', 12, 2)->default(0);
            $table->decimal('total_ttc', 12, 2)->default(0);
            $table->decimal('cout_estime', 12, 2)->default(0);
            $table->decimal('marge', 12, 2)->default(0);
            $table->decimal('taux_marge', 6, 2)->default(0);
            $table->timestamps();

            $table->unique(['devis_id', 'numero_version']);
        });

        Schema::create('com_devis_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id')->constrained('com_devis_versions')->cascadeOnDelete();
            $table->foreignId('prestation_id')->nullable()->constrained('ref_prestations')->nullOnDelete();
            $table->foreignId('package_id')->nullable()->constrained('ref_packages')->nullOnDelete();
            $table->string('libelle_snapshot');
            $table->string('type_snapshot', 30)->default('service');
            $table->string('unite_snapshot', 40)->default('unité');
            $table->unsignedInteger('quantite');
            $table->decimal('prix_vente_unitaire', 12, 2);
            $table->decimal('cout_unitaire_estime', 12, 2)->default(0);
            $table->boolean('cout_manquant')->default(false);
            $table->decimal('remise_montant', 12, 2)->default(0);
            $table->decimal('total_ligne', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('com_remises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id')->constrained('com_devis_versions')->cascadeOnDelete();
            $table->enum('type_remise', ['pourcentage', 'montant'])->default('pourcentage');
            $table->decimal('valeur', 12, 2);
            $table->decimal('montant_calcule', 12, 2)->default(0);
            $table->enum('statut_validation', ['auto_approuvee', 'en_attente', 'approuvee', 'refusee'])->default('auto_approuvee');
            $table->foreignId('demandeur_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('validateur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('date_decision')->nullable();
            $table->text('commentaire')->nullable();
            $table->timestamps();
        });

        Schema::create('com_historique_statuts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('devis_id')->constrained('com_devis')->cascadeOnDelete();
            $table->string('ancien_statut', 40)->nullable();
            $table->string('nouveau_statut', 40);
            $table->foreignId('auteur_id')->constrained('users')->restrictOnDelete();
            $table->text('commentaire')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('com_historique_statuts');
        Schema::dropIfExists('com_remises');
        Schema::dropIfExists('com_devis_lignes');
        Schema::dropIfExists('com_devis_versions');
        Schema::dropIfExists('com_devis');
        Schema::dropIfExists('prj_evenements');
        Schema::dropIfExists('erp_parametres');
    }
};
