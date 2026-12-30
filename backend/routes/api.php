<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\V1\AchatsController;
use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DevisController;
use App\Http\Controllers\Api\V1\EvenementController;
use App\Http\Controllers\Api\V1\LogistiqueController;
use App\Http\Controllers\Api\V1\ReferentielController;
use App\Http\Controllers\Api\V1\SessionSalleController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', function (): JsonResponse {
    try {
        DB::connection()->getPdo();
        DB::select('SELECT 1');

        return response()->json([
            'status' => 'ok',
            'app' => config('app.name'),
            'database' => [
                'connected' => true,
                'driver' => config('database.default'),
                'name' => DB::connection()->getDatabaseName(),
            ],
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'status' => 'error',
            'app' => config('app.name'),
            'database' => [
                'connected' => false,
                'driver' => config('database.default'),
                'message' => config('app.debug') ? $e->getMessage() : 'Impossible de se connecter à la base de données.',
            ],
        ], 503);
    }
});

Route::prefix('auth')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

Route::prefix('v1')->middleware('auth:sanctum')->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // M0 — Référentiels & Catalogue
    Route::get('/clients', [ReferentielController::class, 'clientsIndex']);
    Route::post('/clients', [ReferentielController::class, 'clientsStore']);
    Route::patch('/clients/{client}', [ReferentielController::class, 'clientsUpdate']);
    Route::post('/clients/{client}/toggle', [ReferentielController::class, 'clientsToggle']);

    Route::get('/catalogue/prestations', [ReferentielController::class, 'prestationsIndex']);
    Route::post('/catalogue/prestations', [ReferentielController::class, 'prestationsStore']);
    Route::patch('/catalogue/prestations/{prestation}', [ReferentielController::class, 'prestationsUpdate']);
    Route::post('/catalogue/prestations/{prestation}/toggle', [ReferentielController::class, 'prestationsToggle']);

    Route::get('/catalogue/packages', [ReferentielController::class, 'packagesIndex']);
    Route::post('/catalogue/packages', [ReferentielController::class, 'packagesStore']);
    Route::post('/catalogue/packages/{package}/toggle', [ReferentielController::class, 'packagesToggle']);

    Route::get('/lieux', [ReferentielController::class, 'lieuxIndex']);
    Route::post('/lieux', [ReferentielController::class, 'lieuxStore']);
    Route::post('/lieux/{lieu}/toggle', [ReferentielController::class, 'lieuxToggle']);
    Route::post('/lieux/{lieu}/salles', [ReferentielController::class, 'sallesStore']);
    Route::post('/salles/{salle}/toggle', [ReferentielController::class, 'sallesToggle']);

    Route::get('/fournisseurs', [ReferentielController::class, 'fournisseursIndex']);
    Route::post('/fournisseurs', [ReferentielController::class, 'fournisseursStore']);
    Route::post('/fournisseurs/{fournisseur}/toggle', [ReferentielController::class, 'fournisseursToggle']);

    // M1 — Commercial & Devis
    Route::get('/devis', [DevisController::class, 'index']);
    Route::post('/devis', [DevisController::class, 'store']);
    Route::get('/devis/{devis}', [DevisController::class, 'show']);
    Route::post('/devis/{devis}/lignes', [DevisController::class, 'addLigne']);
    Route::post('/devis/{devis}/versions', [DevisController::class, 'createVersion']);
    Route::get('/devis/{devis}/versions', [DevisController::class, 'versions']);
    Route::post('/devis/{devis}/remises', [DevisController::class, 'applyRemise']);
    Route::patch('/validations-remise/{remise}', [DevisController::class, 'validerRemise']);
    Route::post('/devis/{devis}/valider', [DevisController::class, 'valider']);
    Route::post('/devis/{devis}/envoyer', [DevisController::class, 'envoyer']);
    Route::patch('/devis/{devis}/statut', [DevisController::class, 'updateStatut']);
    Route::get('/devis/{devis}/pdf', [DevisController::class, 'pdfData']);
    Route::post('/devis/{devis}/convertir', [DevisController::class, 'convertir']);

    // M2 — Événements, Rétroplanning & Tâches
    Route::get('/evenements', [EvenementController::class, 'index']);
    Route::post('/evenements', [EvenementController::class, 'store']);
    Route::get('/evenements/{evenement}', [EvenementController::class, 'show']);
    Route::patch('/evenements/{evenement}', [EvenementController::class, 'update']);
    Route::post('/evenements/{evenement}/generer-planning', [EvenementController::class, 'genererPlanning']);

    Route::get('/planning-modeles', [EvenementController::class, 'modelesIndex']);
    Route::post('/planning-modeles', [EvenementController::class, 'modelesStore']);

    Route::get('/taches', [EvenementController::class, 'tachesIndex']);
    Route::post('/taches', [EvenementController::class, 'tachesStore']);
    Route::patch('/taches/{tache}', [EvenementController::class, 'tachesUpdate']);
    Route::delete('/taches/{tache}', [EvenementController::class, 'tachesDestroy']);

    // M3 — Parc matériel & Logistique
    Route::get('/materiel/disponibilites', [LogistiqueController::class, 'disponibilites']);
    Route::get('/reservations', [LogistiqueController::class, 'reservationsIndex']);
    Route::post('/reservations', [LogistiqueController::class, 'reservationsStore']);
    Route::patch('/reservations/{reservation}', [LogistiqueController::class, 'reservationsUpdate']);
    Route::post('/reservations/{reservation}/annuler', [LogistiqueController::class, 'reservationsAnnuler']);
    Route::post('/reservations/{reservation}/sortie', [LogistiqueController::class, 'reservationsSortie']);
    Route::post('/reservations/{reservation}/retour', [LogistiqueController::class, 'reservationsRetour']);

    Route::get('/incidents', [LogistiqueController::class, 'incidentsIndex']);
    Route::post('/incidents', [LogistiqueController::class, 'incidentsStore']);
    Route::post('/incidents/{incident}/reparation', [LogistiqueController::class, 'incidentsReparation']);
    Route::patch('/incidents/{incident}/cloturer', [LogistiqueController::class, 'incidentsCloturer']);

    // M5 — Lieux & Plans d'implantation (Sessions)
    Route::get('/sessions', [SessionSalleController::class, 'index']);
    Route::post('/sessions', [SessionSalleController::class, 'store']);
    Route::patch('/sessions/{session}', [SessionSalleController::class, 'update']);
    Route::delete('/sessions/{session}', [SessionSalleController::class, 'destroy']);

    // M6 — Achats & Sous-traitance
    Route::get('/achats/demandes', [AchatsController::class, 'demandesIndex']);
    Route::post('/achats/demandes', [AchatsController::class, 'demandesStore']);
    Route::patch('/achats/demandes/{demande}/statut', [AchatsController::class, 'demandesStatut']);

    Route::get('/achats/commandes', [AchatsController::class, 'commandesIndex']);
    Route::post('/achats/commandes', [AchatsController::class, 'commandesStore']);
    Route::patch('/achats/commandes/{commande}/valider', [AchatsController::class, 'commandesValiderHorsBudget']);

    // Paramètres & Utilisateurs
    Route::get('/parametres', [AdminController::class, 'parametresIndex']);
    Route::patch('/parametres', [AdminController::class, 'parametresUpdate']);
    Route::get('/users', [AdminController::class, 'usersIndex']);
    Route::patch('/users/{user}', [AdminController::class, 'userUpdateRole']);
});
