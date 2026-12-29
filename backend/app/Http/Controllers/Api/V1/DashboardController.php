<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AchCommande;
use App\Models\AchDemande;
use App\Models\ComDevis;
use App\Models\ErpParametre;
use App\Models\LogIncident;
use App\Models\LogReservation;
use App\Models\PrjEvenement;
use App\Models\PrjSession;
use App\Models\PrjTache;
use App\Models\RefClient;
use App\Models\RefPrestation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $today = Carbon::today()->format('Y-m-d');

        $user = $request->user();
        $canSeeCommercial = $user?->hasRole('admin', 'direction', 'commercial', 'responsable_commercial', 'chef_projet') ?? false;
        $canSeeAchats = $user?->hasRole('admin', 'direction', 'chef_projet', 'responsable_achats') ?? false;

        $devisParStatut = $canSeeCommercial
            ? ComDevis::query()
                ->selectRaw('statut, COUNT(*) as total, COALESCE(SUM(total_ht), 0) as montant_ht')
                ->groupBy('statut')
                ->get()
                ->keyBy('statut')
            : collect();

        $tachesEnRetard = PrjTache::query()
            ->with(['evenement:id,reference,nom,date_debut', 'responsable:id,name'])
            ->where('statut', '!=', 'terminee')
            ->where('date_echeance', '<', $today)
            ->orderBy('date_echeance')
            ->limit(10)
            ->get();

        $tachesBloquees = PrjTache::query()
            ->where('statut', 'bloquee')
            ->count();

        return response()->json([
            'kpis' => [
                'clients_actifs' => RefClient::query()->where('actif', true)->count(),
                'prestations_actives' => RefPrestation::query()->where('actif', true)->count(),
                'devis_total' => $canSeeCommercial ? ComDevis::query()->count() : null,
                'devis_ca_propose' => $canSeeCommercial
                    ? (float) ComDevis::query()->whereIn('statut', ['envoye', 'accepte', 'converti'])->sum('total_ht')
                    : null,
                'devis_marge_moyenne' => $canSeeCommercial
                    ? round((float) ComDevis::query()->avg('taux_marge'), 2)
                    : null,
                'evenements_actifs' => PrjEvenement::query()->whereNotIn('statut', ['cloture', 'annule'])->count(),
                'taches_en_retard' => PrjTache::query()->where('statut', '!=', 'terminee')->where('date_echeance', '<', $today)->count(),
                'taches_bloquees' => $tachesBloquees,
                'reservations_actives' => LogReservation::query()->whereIn('statut', ['reserve', 'sorti'])->count(),
                'incidents_ouverts' => LogIncident::query()->where('statut', 'ouvert')->count(),
                'sessions_planifiees' => PrjSession::query()->count(),
                'demandes_achat_en_cours' => $canSeeAchats
                    ? AchDemande::query()->whereIn('statut', ['brouillon', 'soumise'])->count()
                    : null,
                'commandes_hors_budget_attente' => $canSeeAchats
                    ? AchCommande::query()->where('statut', 'en_attente_validation')->count()
                    : null,
            ],
            'devis_par_statut' => $devisParStatut,
            'taches_en_retard' => $tachesEnRetard,
            'parametres' => ErpParametre::query()->pluck('valeur', 'cle'),
            'utilisateurs' => User::query()->select(['id', 'name', 'email', 'role', 'actif'])->where('actif', true)->orderBy('name')->get(),
        ]);
    }
}
