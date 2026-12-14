<?php

namespace Tests\Feature;

use App\Models\ErpParametre;
use App\Models\PrjEvenement;
use App\Models\PrjPlanningModele;
use App\Models\RefClient;
use App\Models\RefFournisseur;
use App\Models\RefLieu;
use App\Models\RefPrestation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ErpModulesTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $role, string $email): User
    {
        return User::factory()->create([
            'email' => $email,
            'role' => $role,
            'actif' => true,
        ]);
    }

    public function test_m1_m2_m3_quote_margin_versions_discount_and_atomic_conversion(): void
    {
        ErpParametre::create(['cle' => 'seuil_remise_pourcent', 'valeur' => '10']);
        ErpParametre::create(['cle' => 'marge_minimale_pourcent', 'valeur' => '15']);

        $commercial = $this->createUserWithRole('commercial', 'comm@test.ma');
        $direction = $this->createUserWithRole('direction', 'dir@test.ma');
        $client = RefClient::create([
            'code' => 'CLI-T1',
            'nom' => 'Client Test',
            'type' => 'entreprise',
            'email' => 'cli@test.ma',
        ]);
        $mat = RefPrestation::create([
            'reference' => 'MAT-1',
            'categorie' => 'Vidéo',
            'designation' => 'Écran LED',
            'unite' => 'unité',
            'type' => 'materiel',
            'quantite_parc' => 2,
            'prix_vente' => 8500,
            'cout_estime' => 6100,
            'actif' => true,
        ]);
        $srv = RefPrestation::create([
            'reference' => 'SRV-1',
            'categorie' => 'Technique',
            'designation' => 'Régie',
            'unite' => 'jour',
            'type' => 'service',
            'quantite_parc' => 0,
            'prix_vente' => 3000,
            'cout_estime' => 1900,
            'actif' => true,
        ]);

        // F1 + F2: Create quote -> 11 500 HT, cost 8 000 => margin 3 500 (30.43%)
        $res = $this->actingAs($commercial)->postJson('/api/v1/devis', [
            'intitule' => 'Colloque Test',
            'client_id' => $client->id,
            'date_validite' => now()->addDays(15)->format('Y-m-d'),
            'date_debut_souhaitee' => now()->addDays(20)->format('Y-m-d'),
            'date_fin_souhaitee' => now()->addDays(21)->format('Y-m-d'),
            'lignes' => [
                ['prestation_id' => $mat->id, 'quantite' => 1],
                ['prestation_id' => $srv->id, 'quantite' => 1],
            ],
        ]);

        $res->assertCreated()
            ->assertJsonPath('data.total_ht', '11500.00')
            ->assertJsonPath('data.cout_estime', '8000.00')
            ->assertJsonPath('data.marge', '3500.00')
            ->assertJsonPath('data.taux_marge', '30.43');

        $devisId = $res->json('data.id');

        // Snapshot rule: updating catalog price does not change existing quote lines
        $mat->update(['prix_vente' => 9999]);
        $this->actingAs($commercial)
            ->getJson("/api/v1/devis/{$devisId}")
            ->assertOk()
            ->assertJsonPath('data.total_ht', '11500.00');

        // F4: Discount > 10% requires manager validation
        $remiseRes = $this->actingAs($commercial)->postJson("/api/v1/devis/{$devisId}/remises", [
            'type_remise' => 'pourcentage',
            'valeur' => 15,
            'commentaire' => 'Client fidèle',
        ]);
        $remiseRes->assertOk()->assertJsonPath('needs_validation', true);
        $remiseId = $remiseRes->json('remise.id');

        // Commercial cannot approve own discount (403)
        $this->actingAs($commercial)
            ->patchJson("/api/v1/validations-remise/{$remiseId}", ['decision' => 'approuvee'])
            ->assertForbidden();

        // Direction approves
        $this->actingAs($direction)
            ->patchJson("/api/v1/validations-remise/{$remiseId}", ['decision' => 'approuvee'])
            ->assertOk()
            ->assertJsonPath('data.statut', 'pret_a_envoyer');

        // F3: Send and create version 2 without erasing v1
        $this->actingAs($commercial)->postJson("/api/v1/devis/{$devisId}/envoyer")->assertOk();
        $this->actingAs($commercial)->postJson("/api/v1/devis/{$devisId}/versions", [
            'motif' => 'Ajout 3 écrans (stock dépassé pour tester rollback)',
            'lignes' => [
                ['prestation_id' => $mat->id, 'quantite' => 5],
            ],
        ])->assertCreated();

        $this->actingAs($commercial)
            ->getJson("/api/v1/devis/{$devisId}/versions")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // Accept and try conversion -> fails atomically because parc=2 < 5
        $this->actingAs($commercial)->patchJson("/api/v1/devis/{$devisId}/statut", ['statut' => 'accepte'])->assertOk();
        $this->actingAs($commercial)->postJson("/api/v1/devis/{$devisId}/convertir")->assertUnprocessable();
        $this->assertDatabaseCount('prj_evenements', 0);

        // New quote with valid quantity (2 <= parc 2), accept & convert atomically
        $devis2Id = $this->actingAs($commercial)->postJson('/api/v1/devis', [
            'intitule' => 'Colloque Valide',
            'client_id' => $client->id,
            'date_validite' => now()->addDays(15)->format('Y-m-d'),
            'date_debut_souhaitee' => now()->addDays(20)->format('Y-m-d'),
            'date_fin_souhaitee' => now()->addDays(21)->format('Y-m-d'),
            'lignes' => [['prestation_id' => $mat->id, 'quantite' => 2]],
        ])->assertCreated()->json('data.id');
        $this->actingAs($commercial)->patchJson("/api/v1/devis/{$devis2Id}/statut", ['statut' => 'accepte'])->assertOk();
        $this->actingAs($commercial)->postJson("/api/v1/devis/{$devis2Id}/convertir")
            ->assertOk()
            ->assertJsonPath('devis.statut', 'converti');

        $this->assertDatabaseCount('prj_evenements', 1);
        $this->assertDatabaseCount('log_reservations', 1);

        // Double conversion forbidden
        $this->actingAs($commercial)->postJson("/api/v1/devis/{$devis2Id}/convertir")->assertUnprocessable();
    }

    public function test_m2_retroplanning_and_task_dependencies(): void
    {
        $utilisateur = $this->createUserWithRole('utilisateur', 'user@test.ma');
        $client = RefClient::create(['code' => 'C2', 'nom' => 'C2', 'type' => 'entreprise', 'email' => 'c2@test.ma']);
        $evt = PrjEvenement::create([
            'reference' => 'EVT-T1',
            'nom' => 'Salon Test',
            'client_id' => $client->id,
            'responsable_id' => $utilisateur->id,
            'date_montage' => '2026-06-19',
            'date_debut' => '2026-06-20',
            'date_fin' => '2026-06-21',
            'date_demontage' => '2026-06-22',
            'statut' => 'a_preparer',
        ]);

        $modele = PrjPlanningModele::create(['nom' => 'Standard', 'actif' => true]);
        $modele->taches()->create(['titre' => 'Réserver lieu', 'decalage_jours' => -90, 'duree_jours' => 1, 'priorite' => 'haute', 'ordre' => 1]);

        $this->actingAs($utilisateur)
            ->postJson("/api/v1/evenements/{$evt->id}/generer-planning", ['modele_id' => $modele->id])
            ->assertCreated()
            ->assertJsonPath('data.0.date_debut', '2026-03-22');

        $t1 = $this->actingAs($utilisateur)->postJson('/api/v1/taches', [
            'evenement_id' => $evt->id,
            'responsable_id' => $utilisateur->id,
            'titre' => 'Valider invités',
            'date_debut' => '2026-06-01',
            'date_echeance' => '2026-06-03',
        ])->assertCreated()->json('data');

        $t2 = $this->actingAs($utilisateur)->postJson('/api/v1/taches', [
            'evenement_id' => $evt->id,
            'responsable_id' => $utilisateur->id,
            'depend_de_tache_id' => $t1['id'],
            'titre' => 'Envoyer invitations',
            'date_debut' => '2026-06-04',
            'date_echeance' => '2026-06-05',
        ])->assertCreated()->assertJsonPath('data.statut', 'bloquee')->json('data');

        // Cannot start blocked task while prerequisite incomplete
        $this->actingAs($utilisateur)->patchJson("/api/v1/taches/{$t2['id']}", ['statut' => 'en_cours'])->assertUnprocessable();

        // Circular dependency forbidden
        $this->actingAs($utilisateur)->patchJson("/api/v1/taches/{$t1['id']}", ['depend_de_tache_id' => $t2['id']])->assertUnprocessable();
    }

    public function test_m3_logistics_availability_checkout_return_and_incidents(): void
    {
        $utilisateur = $this->createUserWithRole('utilisateur', 'user3@test.ma');
        $comm = $this->createUserWithRole('commercial', 'c3@test.ma');
        $client = RefClient::create(['code' => 'C3', 'nom' => 'C3', 'type' => 'entreprise', 'email' => 'c3@test.ma']);
        $evt = PrjEvenement::create([
            'reference' => 'EVT-T3',
            'nom' => 'Gala Test',
            'client_id' => $client->id,
            'responsable_id' => $utilisateur->id,
            'date_montage' => '2026-07-01',
            'date_debut' => '2026-07-02',
            'date_fin' => '2026-07-02',
            'date_demontage' => '2026-07-03',
            'statut' => 'en_preparation',
        ]);
        $proj = RefPrestation::create([
            'reference' => 'MAT-P10',
            'categorie' => 'Éclairage',
            'designation' => 'Projecteur',
            'unite' => 'unité',
            'type' => 'materiel',
            'quantite_parc' => 10,
            'prix_vente' => 100,
            'cout_estime' => 50,
            'actif' => true,
        ]);

        // Commercial cannot create manual reservation (403)
        $this->actingAs($comm)->postJson('/api/v1/reservations', [
            'evenement_id' => $evt->id,
            'prestation_id' => $proj->id,
            'quantite' => 4,
        ])->assertForbidden();

        // Utilisateur reserves 4 -> 6 left
        $res = $this->actingAs($utilisateur)->postJson('/api/v1/reservations', [
            'evenement_id' => $evt->id,
            'prestation_id' => $proj->id,
            'quantite' => 4,
        ])->assertCreated()->json('data');

        $this->actingAs($utilisateur)
            ->getJson('/api/v1/materiel/disponibilites?du=2026-07-01&au=2026-07-03')
            ->assertOk()
            ->assertJsonPath('data.0.disponible', 6);

        // Cannot reserve 7 more (> 6)
        $this->actingAs($utilisateur)->postJson('/api/v1/reservations', [
            'evenement_id' => $evt->id,
            'prestation_id' => $proj->id,
            'quantite' => 7,
        ])->assertUnprocessable();

        // Checkout 4 -> cannot cancel once shipped; cannot return 5 (> 4)
        $this->actingAs($utilisateur)->postJson("/api/v1/reservations/{$res['id']}/sortie", ['quantite' => 4])->assertOk();
        $this->actingAs($utilisateur)->postJson("/api/v1/reservations/{$res['id']}/annuler")->assertUnprocessable();
        $this->actingAs($utilisateur)->postJson("/api/v1/reservations/{$res['id']}/retour", ['quantite' => 5])->assertUnprocessable();

        // Incident reduces availability by 2 and increments event cout_reel
        $this->actingAs($utilisateur)->postJson('/api/v1/incidents', [
            'evenement_id' => $evt->id,
            'prestation_id' => $proj->id,
            'type' => 'casse',
            'quantite' => 2,
            'cout' => 500,
        ])->assertCreated();

        $this->actingAs($utilisateur)
            ->getJson('/api/v1/materiel/disponibilites?du=2026-07-01&au=2026-07-03')
            ->assertOk()
            ->assertJsonPath('data.0.disponible', 4);
        $this->assertEquals(500.0, (float) $evt->fresh()->cout_reel);
    }

    public function test_m5_sessions_right_open_overlap_and_capacity_and_m6_budget_rules(): void
    {
        $utilisateur = $this->createUserWithRole('utilisateur', 'user5@test.ma');
        $direction = $this->createUserWithRole('direction', 'dir5@test.ma');
        $client = RefClient::create(['code' => 'C4', 'nom' => 'C4', 'type' => 'entreprise', 'email' => 'c4@test.ma']);
        $lieu = RefLieu::create(['code' => 'L1', 'nom' => 'Centre', 'adresse' => 'Rue 1', 'ville' => 'Casa', 'capacite' => 200]);
        $salle = $lieu->salles()->create([
            'nom' => 'Salle A',
            'capacite_theatre' => 100,
            'capacite_classe' => 50,
            'capacite_cocktail' => 120,
            'capacite_banquet' => 60,
            'capacite_atelier' => 30,
        ]);
        $evt = PrjEvenement::create([
            'reference' => 'EVT-T5',
            'nom' => 'Congrès M5/M6',
            'client_id' => $client->id,
            'lieu_id' => $lieu->id,
            'responsable_id' => $utilisateur->id,
            'date_montage' => '2026-08-09',
            'date_debut' => '2026-08-10',
            'date_fin' => '2026-08-11',
            'date_demontage' => '2026-08-12',
            'budget_prevu' => 5000,
            'statut' => 'en_preparation',
        ]);

        // M5: 09:00-10:00 OK, 10:00-11:00 OK (right-open), 09:30-10:30 Conflict 422, 120 pax in theatre(100) 422
        $this->actingAs($utilisateur)->postJson('/api/v1/sessions', [
            'evenement_id' => $evt->id,
            'salle_id' => $salle->id,
            'nom' => 'Session 1',
            'date_session' => '2026-08-10',
            'heure_debut' => '09:00',
            'heure_fin' => '10:00',
            'type_session' => 'pleniere',
            'nb_participants_prevu' => 80,
            'configuration' => 'theatre',
        ])->assertCreated();

        $this->actingAs($utilisateur)->postJson('/api/v1/sessions', [
            'evenement_id' => $evt->id,
            'salle_id' => $salle->id,
            'nom' => 'Session 2 adjacente',
            'date_session' => '2026-08-10',
            'heure_debut' => '10:00',
            'heure_fin' => '11:00',
            'type_session' => 'atelier',
            'nb_participants_prevu' => 25,
            'configuration' => 'atelier',
        ])->assertCreated();

        $this->actingAs($utilisateur)->postJson('/api/v1/sessions', [
            'evenement_id' => $evt->id,
            'salle_id' => $salle->id,
            'nom' => 'Session 3 chevauchante',
            'date_session' => '2026-08-10',
            'heure_debut' => '09:30',
            'heure_fin' => '10:30',
            'type_session' => 'atelier',
            'nb_participants_prevu' => 20,
            'configuration' => 'atelier',
        ])->assertUnprocessable();

        $this->actingAs($utilisateur)->postJson('/api/v1/sessions', [
            'evenement_id' => $evt->id,
            'salle_id' => $salle->id,
            'nom' => 'Session trop grande',
            'date_session' => '2026-08-11',
            'heure_debut' => '09:00',
            'heure_fin' => '11:00',
            'type_session' => 'pleniere',
            'nb_participants_prevu' => 150,
            'configuration' => 'theatre',
        ])->assertUnprocessable();

        // M6: Purchase request + over-budget order validation & single cost imputation
        $fourn = RefFournisseur::create([
            'code' => 'F1',
            'nom' => 'Fournisseur Test',
            'categorie_service' => 'Traiteur',
            'email' => 'f1@test.ma',
        ]);

        $cmdOver = $this->actingAs($utilisateur)->postJson('/api/v1/achats/commandes', [
            'evenement_id' => $evt->id,
            'fournisseur_id' => $fourn->id,
            'objet' => 'Dîner hors budget',
            'quantite' => 100,
            'prix_unitaire' => 80, // 8000 > budget 5000
        ])->assertCreated()
            ->assertJsonPath('data.hors_budget', true)
            ->assertJsonPath('data.statut', 'en_attente_validation')
            ->json('data');

        // Not imputed yet
        $this->assertEquals(0.0, (float) $evt->fresh()->cout_reel);

        // Utilisateur cannot validate over-budget (403)
        $this->actingAs($utilisateur)
            ->patchJson("/api/v1/achats/commandes/{$cmdOver['id']}/valider", ['decision' => 'validee'])
            ->assertForbidden();

        // Direction approves -> imputed once
        $this->actingAs($direction)
            ->patchJson("/api/v1/achats/commandes/{$cmdOver['id']}/valider", ['decision' => 'validee'])
            ->assertOk()
            ->assertJsonPath('data.statut', 'validee');

        $this->assertEquals(8000.0, (float) $evt->fresh()->cout_reel);

        // Re-validating refused (no double imputation)
        $this->actingAs($direction)
            ->patchJson("/api/v1/achats/commandes/{$cmdOver['id']}/valider", ['decision' => 'validee'])
            ->assertUnprocessable();
        $this->assertEquals(8000.0, (float) $evt->fresh()->cout_reel);
    }
}
