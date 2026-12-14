<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ref_clients', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('nom');
            $table->enum('type', ['entreprise', 'particulier', 'institution'])->default('entreprise');
            $table->string('contact')->nullable();
            $table->string('email')->unique();
            $table->string('telephone', 40)->nullable();
            $table->text('adresse')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('ref_prestations', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 50)->unique();
            $table->string('categorie', 100);
            $table->string('designation');
            $table->text('description')->nullable();
            $table->string('unite', 40)->default('unité');
            $table->enum('type', ['service', 'materiel'])->default('service');
            $table->unsignedInteger('quantite_parc')->default(0);
            $table->string('etat_materiel', 40)->default('disponible');
            $table->decimal('prix_vente', 12, 2)->default(0);
            $table->decimal('cout_estime', 12, 2)->default(0);
            $table->boolean('actif')->default(true);
            $table->timestamps();

            $table->index(['type', 'actif']);
        });

        Schema::create('ref_packages', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('nom');
            $table->text('description')->nullable();
            $table->decimal('prix_package', 12, 2)->default(0);
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('ref_package_prestations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('ref_packages')->cascadeOnDelete();
            $table->foreignId('prestation_id')->constrained('ref_prestations')->restrictOnDelete();
            $table->unsignedInteger('quantite')->default(1);
            $table->timestamps();

            $table->unique(['package_id', 'prestation_id']);
        });

        Schema::create('ref_lieux', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('nom');
            $table->string('adresse');
            $table->string('ville', 100);
            $table->unsignedInteger('capacite')->default(0);
            $table->string('contact')->nullable();
            $table->string('telephone', 40)->nullable();
            $table->string('email')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('ref_salles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lieu_id')->constrained('ref_lieux')->cascadeOnDelete();
            $table->string('nom');
            $table->boolean('decoupable')->default(false);
            $table->unsignedInteger('capacite_theatre')->default(0);
            $table->unsignedInteger('capacite_classe')->default(0);
            $table->unsignedInteger('capacite_cocktail')->default(0);
            $table->unsignedInteger('capacite_banquet')->default(0);
            $table->unsignedInteger('capacite_atelier')->default(0);
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('ref_fournisseurs', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('nom');
            $table->string('categorie_service', 100);
            $table->string('contact')->nullable();
            $table->string('email')->unique();
            $table->string('telephone', 40)->nullable();
            $table->string('conditions_paiement', 150)->default('30 jours fin de mois');
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ref_fournisseurs');
        Schema::dropIfExists('ref_salles');
        Schema::dropIfExists('ref_lieux');
        Schema::dropIfExists('ref_package_prestations');
        Schema::dropIfExists('ref_packages');
        Schema::dropIfExists('ref_prestations');
        Schema::dropIfExists('ref_clients');
    }
};
