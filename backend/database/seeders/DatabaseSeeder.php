<?php

namespace Database\Seeders;

use App\Models\AchCommande;
use App\Models\AchDemande;
use App\Models\ComDevis;
use App\Models\ComDevisLigne;
use App\Models\ComDevisVersion;
use App\Models\ComHistoriqueStatut;
use App\Models\ErpParametre;
use App\Models\LogReservation;
use App\Models\PrjEvenement;
use App\Models\PrjPlanningModele;
use App\Models\PrjSession;
use App\Models\PrjTache;
use App\Models\RefClient;
use App\Models\RefFournisseur;
use App\Models\RefLieu;
use App\Models\RefPackage;
use App\Models\RefPrestation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('password');

        $admin = User::updateOrCreate(['email' => 'admin@gestevents.ma'], [
            'name' => 'Administrateur ERP',
            'password' => $password,
            'role' => 'admin',
            'actif' => true,
        ]);
        $commercial = User::updateOrCreate(['email' => 'commercial@gestevents.ma'], [
            'name' => 'Salma Benali (Commercial)',
            'password' => $password,
            'role' => 'commercial',
            'actif' => true,
        ]);
        $respCommercial = User::updateOrCreate(['email' => 'resp.commercial@gestevents.ma'], [
            'name' => 'Karim Idrissi (Resp. Commercial)',
            'password' => $password,
            'role' => 'responsable_commercial',
            'actif' => true,
        ]);
        $chefProjet = User::updateOrCreate(['email' => 'chef.projet@gestevents.ma'], [
            'name' => 'Youssef Tazi (Chef de projet)',
            'password' => $password,
            'role' => 'chef_projet',
            'actif' => true,
        ]);
        $logisticien = User::updateOrCreate(['email' => 'logisticien@gestevents.ma'], [
            'name' => 'Amine Berrada (Logisticien)',
            'password' => $password,
            'role' => 'logisticien',
            'actif' => true,
        ]);
        $respAchats = User::updateOrCreate(['email' => 'achats@gestevents.ma'], [
            'name' => 'Nadia Chraibi (Resp. Achats)',
            'password' => $password,
            'role' => 'responsable_achats',
            'actif' => true,
        ]);
        $direction = User::updateOrCreate(['email' => 'direction@gestevents.ma'], [
            'name' => 'Omar El Fassi (Direction)',
            'password' => $password,
            'role' => 'direction',
            'actif' => true,
        ]);

        ErpParametre::updateOrCreate(['cle' => 'seuil_remise_pourcent'], [
            'valeur' => '10',
            'description' => 'Seuil maximal de remise (%) sans validation responsable commercial',
        ]);
        ErpParametre::updateOrCreate(['cle' => 'marge_minimale_pourcent'], [
            'valeur' => '15',
            'description' => 'Taux de marge minimale (%) avant validation obligatoire',
        ]);

        // M0 — Clients
        $c1 = RefClient::updateOrCreate(['code' => 'CLI-001'], [
            'nom' => 'Atlas Tech Maroc',
            'type' => 'entreprise',
            'contact' => 'Hicham Alami',
            'email' => 'h.alami@atlastech.ma',
            'telephone' => '+212 6 61 11 22 33',
            'adresse' => 'Technopark, Casablanca',
            'actif' => true,
        ]);
        $c2 = RefClient::updateOrCreate(['code' => 'CLI-002'], [
            'nom' => 'Université HEEC Marrakech',
            'type' => 'institution',
            'contact' => 'Dr. Rachid Mansouri',
            'email' => 'contact@heec.ac.ma',
            'telephone' => '+212 5 24 44 55 66',
            'adresse' => 'Avenue Mohammed VI, Marrakech',
            'actif' => true,
        ]);

        // M0 — Prestations & Matériel
        $pSon = RefPrestation::updateOrCreate(['reference' => 'MAT-SON-01'], [
            'categorie' => 'Sonorisation',
            'designation' => 'Système Sonorisation Line Array',
            'description' => 'Pack audio conférence / plénière haute puissance',
            'unite' => 'pack',
            'type' => 'materiel',
            'quantite_parc' => 4,
            'etat_materiel' => 'disponible',
            'prix_vente' => 4500,
            'cout_estime' => 1800,
            'actif' => true,
        ]);
        $pProj = RefPrestation::updateOrCreate(['reference' => 'MAT-ECL-02'], [
            'categorie' => 'Éclairage',
            'designation' => 'Projecteur LED Scénique',
            'description' => 'Projecteur DMX haute luminosité',
            'unite' => 'unité',
            'type' => 'materiel',
            'quantite_parc' => 10,
            'etat_materiel' => 'disponible',
            'prix_vente' => 450,
            'cout_estime' => 150,
            'actif' => true,
        ]);
        $pEcran = RefPrestation::updateOrCreate(['reference' => 'MAT-VID-03'], [
            'categorie' => 'Vidéo',
            'designation' => 'Écran LED 4K 4x2.5m',
            'description' => 'Mur d’image LED modulaire',
            'unite' => 'unité',
            'type' => 'materiel',
            'quantite_parc' => 3,
            'etat_materiel' => 'disponible',
            'prix_vente' => 8500,
            'cout_estime' => 4200,
            'actif' => true,
        ]);
        $pRegie = RefPrestation::updateOrCreate(['reference' => 'SRV-REG-01'], [
            'categorie' => 'Technique',
            'designation' => 'Régie technique son & lumière',
            'description' => 'Équipe de 2 techniciens sur place',
            'unite' => 'jour',
            'type' => 'service',
            'quantite_parc' => 0,
            'prix_vente' => 3200,
            'cout_estime' => 1900,
            'actif' => true,
        ]);
        $pHotesse = RefPrestation::updateOrCreate(['reference' => 'SRV-ACC-02'], [
            'categorie' => 'Accueil',
            'designation' => 'Accueil & émargement (hôtesse)',
            'description' => 'Prestation d’accueil participants',
            'unite' => 'jour',
            'type' => 'service',
            'quantite_parc' => 0,
            'prix_vente' => 950,
            'cout_estime' => 550,
            'actif' => true,
        ]);

        // M0 — Package
        $pkg = RefPackage::updateOrCreate(['code' => 'PKG-CONF-01'], [
            'nom' => 'Pack Conférence Premium',
            'description' => 'Sonorisation + 4 Projecteurs LED + Régie 1 jour',
            'prix_package' => 8800,
            'actif' => true,
        ]);
        $pkg->prestations()->sync([
            $pSon->id => ['quantite' => 1],
            $pProj->id => ['quantite' => 4],
            $pRegie->id => ['quantite' => 1],
        ]);

        // M0 — Lieux & Salles
        $lieu1 = RefLieu::updateOrCreate(['code' => 'LIEU-CAS-01'], [
            'nom' => 'Palais des Congrès Anfa',
            'adresse' => '120 Boulevard d’Anfa',
            'ville' => 'Casablanca',
            'capacite' => 450,
            'contact' => 'Mounir Bennani',
            'telephone' => '+212 5 22 99 88 77',
            'email' => 'events@palaisanfa.ma',
            'actif' => true,
        ]);
        $sallePleniere = $lieu1->salles()->firstOrCreate(['nom' => 'Auditorium Plénière'], [
            'decoupable' => false,
            'capacite_theatre' => 300,
            'capacite_classe' => 160,
            'capacite_cocktail' => 350,
            'capacite_banquet' => 180,
            'capacite_atelier' => 40,
            'actif' => true,
        ]);
        $salleAtelier = $lieu1->salles()->firstOrCreate(['nom' => 'Salle Atlas (Atelier)'], [
            'decoupable' => true,
            'capacite_theatre' => 80,
            'capacite_classe' => 50,
            'capacite_cocktail' => 90,
            'capacite_banquet' => 48,
            'capacite_atelier' => 35,
            'actif' => true,
        ]);

        // M0 — Fournisseurs
        $fTraiteur = RefFournisseur::updateOrCreate(['code' => 'FRN-001'], [
            'nom' => 'Maison Gourmande Traiteur',
            'categorie_service' => 'Restauration & Gala',
            'contact' => 'Laila Fassi',
            'email' => 'devis@maisongourmande.ma',
            'telephone' => '+212 5 22 33 44 55',
            'conditions_paiement' => '30% acompte, solde à 15 jours',
            'actif' => true,
        ]);
        RefFournisseur::updateOrCreate(['code' => 'FRN-002'], [
            'nom' => 'PrintExpo Signalétique',
            'categorie_service' => 'Impression & Scénographie',
            'contact' => 'Samir Kabbaj',
            'email' => 'commandes@printexpo.ma',
            'telephone' => '+212 5 22 77 66 55',
            'conditions_paiement' => 'À réception',
            'actif' => true,
        ]);

        // M2 — Modèle de rétroplanning
        $modele = PrjPlanningModele::firstOrCreate(['nom' => 'Conférence / Congrès Standard'], [
            'type_evenement' => 'Conférence',
            'description' => 'Modèle type de préparation d’événement confirmé (J-90 à J-1)',
            'actif' => true,
        ]);
        if ($modele->taches()->count() === 0) {
            $modele->taches()->createMany([
                ['titre' => 'Réserver le lieu', 'decalage_jours' => -90, 'duree_jours' => 3, 'priorite' => 'haute', 'ordre' => 1],
                ['titre' => 'Envoyer les invitations', 'decalage_jours' => -45, 'duree_jours' => 5, 'priorite' => 'normale', 'ordre' => 2],
                ['titre' => 'Confirmer le traiteur', 'decalage_jours' => -14, 'duree_jours' => 2, 'priorite' => 'haute', 'ordre' => 3],
                ['titre' => 'Briefing de l’équipe', 'decalage_jours' => -1, 'duree_jours' => 1, 'priorite' => 'haute', 'ordre' => 4],
            ]);
        }

        // M1 + M2 + M3 + M5 + M6 — Exemple intégré
        if (PrjEvenement::query()->count() === 0) {
            $eventDebut = Carbon::now()->addDays(20)->format('Y-m-d');
            $eventFin = Carbon::now()->addDays(21)->format('Y-m-d');
            $eventMontage = Carbon::parse($eventDebut)->subDay()->format('Y-m-d');
            $eventDemontage = Carbon::parse($eventFin)->addDay()->format('Y-m-d');

            $evt = PrjEvenement::create([
                'reference' => 'EVT-' . date('Y') . '-0001',
                'nom' => 'Forum Innovation Tech 2026',
                'type_evenement' => 'Conférence',
                'client_id' => $c1->id,
                'lieu_id' => $lieu1->id,
                'responsable_id' => $chefProjet->id,
                'date_montage' => $eventMontage,
                'date_debut' => $eventDebut,
                'date_fin' => $eventFin,
                'date_demontage' => $eventDemontage,
                'budget_prevu' => 25000,
                'cout_reel' => 12000,
                'statut' => 'en_preparation',
                'notes' => 'Événement annuel Atlas Tech Maroc — 250 participants attendus.',
            ]);

            // Tâches M2 (dont 1 en retard pour démonstration des alertes)
            $t1 = PrjTache::create([
                'evenement_id' => $evt->id,
                'responsable_id' => $chefProjet->id,
                'titre' => 'Valider la liste des invités',
                'description' => 'Consolidation finale des VIP et intervenants',
                'date_debut' => Carbon::now()->subDays(6)->format('Y-m-d'),
                'date_echeance' => Carbon::now()->subDays(2)->format('Y-m-d'),
                'duree_jours' => 4,
                'priorite' => 'haute',
                'statut' => 'en_cours',
            ]);
            PrjTache::create([
                'evenement_id' => $evt->id,
                'responsable_id' => $commercial->id,
                'depend_de_tache_id' => $t1->id,
                'titre' => 'Envoyer les badges & invitations',
                'description' => 'Dépend de la validation de la liste des invités',
                'date_debut' => Carbon::now()->addDay()->format('Y-m-d'),
                'date_echeance' => Carbon::now()->addDays(4)->format('Y-m-d'),
                'duree_jours' => 3,
                'priorite' => 'normale',
                'statut' => 'bloquee',
            ]);

            // Réservation M3
            LogReservation::create([
                'evenement_id' => $evt->id,
                'prestation_id' => $pProj->id,
                'quantite' => 4,
                'quantite_sortie' => 0,
                'quantite_retournee' => 0,
                'date_debut' => $eventMontage,
                'date_fin' => $eventDemontage,
                'statut' => 'reserve',
            ]);

            // Sessions M5
            PrjSession::create([
                'evenement_id' => $evt->id,
                'salle_id' => $sallePleniere->id,
                'nom' => 'Plénière d’ouverture IA & Cloud',
                'date_session' => $eventDebut,
                'heure_debut' => '09:00',
                'heure_fin' => '11:00',
                'type_session' => 'pleniere',
                'nb_participants_prevu' => 240,
                'configuration' => 'theatre',
                'capacite_max' => $sallePleniere->capacite_theatre,
            ]);
            PrjSession::create([
                'evenement_id' => $evt->id,
                'salle_id' => $salleAtelier->id,
                'nom' => 'Atelier Cybersécurité',
                'date_session' => $eventDebut,
                'heure_debut' => '11:00',
                'heure_fin' => '12:30',
                'type_session' => 'atelier',
                'nb_participants_prevu' => 30,
                'configuration' => 'atelier',
                'capacite_max' => $salleAtelier->capacite_atelier,
            ]);

            // M6 — Demande & Commande
            $demande = AchDemande::create([
                'reference' => 'DA-' . date('Y') . '-0001',
                'evenement_id' => $evt->id,
                'fournisseur_id' => $fTraiteur->id,
                'demandeur_id' => $chefProjet->id,
                'besoin' => 'Buffet déjeuner 250 personnes',
                'quantite' => 250,
                'cout_estime' => 12000,
                'statut' => 'validee',
            ]);
            AchCommande::create([
                'numero' => 'CMD-' . date('Y') . '-0001',
                'demande_id' => $demande->id,
                'evenement_id' => $evt->id,
                'fournisseur_id' => $fTraiteur->id,
                'createur_id' => $respAchats->id,
                'objet' => 'Prestation traiteur déjeuner J1',
                'quantite' => 250,
                'prix_unitaire' => 48,
                'montant_total' => 12000,
                'hors_budget' => false,
                'statut' => 'validee',
                'impute_cout_reel' => true,
            ]);
        }

        if (ComDevis::query()->count() === 0) {
            $devis = ComDevis::create([
                'numero' => 'DEV-' . date('Y') . '-0001',
                'intitule' => 'Colloque Annuel HEEC',
                'type_evenement' => 'Colloque',
                'client_id' => $c2->id,
                'lieu_id' => $lieu1->id,
                'commercial_id' => $commercial->id,
                'date_creation' => now()->format('Y-m-d'),
                'date_validite' => now()->addDays(30)->format('Y-m-d'),
                'date_debut_souhaitee' => now()->addDays(45)->format('Y-m-d'),
                'date_fin_souhaitee' => now()->addDays(46)->format('Y-m-d'),
                'statut' => 'envoye',
                'taux_tva' => 20,
                'total_ht' => 11500,
                'total_tva' => 2300,
                'total_ttc' => 13800,
                'cout_estime' => 8000,
                'marge' => 3500,
                'taux_marge' => 30.43,
                'conditions_paiement' => '50% à la signature, 50% J-7.',
                'date_envoi' => now()->subDays(2),
            ]);

            $version = ComDevisVersion::create([
                'devis_id' => $devis->id,
                'numero_version' => 1,
                'auteur_id' => $commercial->id,
                'motif' => 'Proposition initiale',
                'statut_version' => 'envoyee',
                'total_ht' => 11500,
                'total_tva' => 2300,
                'total_ttc' => 13800,
                'cout_estime' => 8000,
                'marge' => 3500,
                'taux_marge' => 30.43,
            ]);

            ComDevisLigne::create([
                'version_id' => $version->id,
                'prestation_id' => $pEcran->id,
                'libelle_snapshot' => $pEcran->designation,
                'type_snapshot' => $pEcran->type,
                'unite_snapshot' => $pEcran->unite,
                'quantite' => 1,
                'prix_vente_unitaire' => 8500,
                'cout_unitaire_estime' => 6100,
                'cout_manquant' => false,
                'remise_montant' => 0,
                'total_ligne' => 8500,
            ]);
            ComDevisLigne::create([
                'version_id' => $version->id,
                'prestation_id' => $pRegie->id,
                'libelle_snapshot' => $pRegie->designation,
                'type_snapshot' => $pRegie->type,
                'unite_snapshot' => $pRegie->unite,
                'quantite' => 1,
                'prix_vente_unitaire' => 3000,
                'cout_unitaire_estime' => 1900,
                'cout_manquant' => false,
                'remise_montant' => 0,
                'total_ligne' => 3000,
            ]);

            $devis->update(['version_courante_id' => $version->id]);

            ComHistoriqueStatut::create([
                'devis_id' => $devis->id,
                'ancien_statut' => 'brouillon',
                'nouveau_statut' => 'envoye',
                'auteur_id' => $respCommercial->id,
                'commentaire' => 'Devis validé et transmis au client.',
            ]);
        }
    }
}
