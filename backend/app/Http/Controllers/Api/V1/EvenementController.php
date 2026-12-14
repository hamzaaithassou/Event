<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\LogReservation;
use App\Models\PrjEvenement;
use App\Models\PrjPlanningModele;
use App\Models\PrjTache;
use App\Services\PlanningService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EvenementController extends Controller
{
    public function __construct(private readonly PlanningService $planningService) {}

    public function index(Request $request): JsonResponse
    {
        $query = PrjEvenement::query()
            ->with(['client', 'lieu', 'responsable:id,name', 'devisSource:id,numero,evenement_id'])
            ->withCount(['taches', 'sessions', 'reservations']);

        if ($statut = $request->input('statut')) {
            $query->where('statut', $statut);
        }

        return response()->json(['data' => $query->orderBy('date_debut')->get()]);
    }

    public function show(PrjEvenement $evenement): JsonResponse
    {
        return response()->json([
            'data' => $evenement->load([
                'client',
                'lieu.salles',
                'responsable:id,name,email',
                'devisSource:id,numero,evenement_id,total_ht,total_ttc',
                'taches.responsable:id,name',
                'taches.prerequis:id,titre,statut',
                'sessions.salle',
                'reservations.prestation',
                'incidents.prestation',
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! $request->user()?->hasRole('admin', 'direction', 'utilisateur')) {
            abort(403, 'Accès refusé.');
        }

        $data = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'type_evenement' => ['nullable', 'string', 'max:100'],
            'client_id' => ['required', 'exists:ref_clients,id'],
            'lieu_id' => ['nullable', 'exists:ref_lieux,id'],
            'responsable_id' => ['required', 'exists:users,id'],
            'date_montage' => ['required', 'date'],
            'date_debut' => ['required', 'date', 'after_or_equal:date_montage'],
            'date_fin' => ['required', 'date', 'after_or_equal:date_debut'],
            'date_demontage' => ['required', 'date', 'after_or_equal:date_fin'],
            'budget_prevu' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
        ]);

        $data['reference'] = 'EVT-' . date('Y') . '-' . str_pad((string) (PrjEvenement::query()->max('id') + 1), 4, '0', STR_PAD_LEFT);
        $data['statut'] = 'a_preparer';

        $evenement = PrjEvenement::create($data)->load(['client', 'lieu', 'responsable:id,name']);

        return response()->json(['data' => $evenement], 201);
    }

    public function update(Request $request, PrjEvenement $evenement): JsonResponse
    {
        if (! $request->user()?->hasRole('admin', 'direction', 'utilisateur')) {
            abort(403, 'Accès refusé.');
        }
        if ($evenement->statut === 'cloture') {
            return response()->json(['message' => 'Un événement clôturé est en lecture seule.'], 422);
        }

        $data = $request->validate([
            'nom' => ['sometimes', 'required', 'string', 'max:255'],
            'lieu_id' => ['nullable', 'exists:ref_lieux,id'],
            'responsable_id' => ['sometimes', 'required', 'exists:users,id'],
            'date_montage' => ['sometimes', 'date'],
            'date_debut' => ['sometimes', 'date'],
            'date_fin' => ['sometimes', 'date'],
            'date_demontage' => ['sometimes', 'date'],
            'budget_prevu' => ['sometimes', 'numeric', 'min:0'],
            'statut' => ['sometimes', Rule::in(['a_preparer', 'en_preparation', 'pret', 'cloture', 'annule'])],
            'notes' => ['nullable', 'string'],
        ]);

        $dateDebut = Carbon::parse($data['date_debut'] ?? $evenement->date_debut);
        $dateFin = Carbon::parse($data['date_fin'] ?? $evenement->date_fin);
        if ($dateFin->lt($dateDebut)) {
            return response()->json(['message' => 'La date de fin ne peut pas être antérieure à la date de début.'], 422);
        }

        $oldDateDebut = Carbon::parse($evenement->date_debut);

        DB::transaction(function () use ($evenement, $data, $oldDateDebut, $dateDebut) {
            $evenement->update($data);

            // If event date shifted, recalculate generated retroplanning tasks
            $diffDays = $oldDateDebut->diffInDays($dateDebut, false);
            if ($diffDays !== 0) {
                foreach ($evenement->taches()->where('generee_par_modele', true)->get() as $tache) {
                    $tache->update([
                        'date_debut' => Carbon::parse($tache->date_debut)->addDays($diffDays)->format('Y-m-d'),
                        'date_echeance' => Carbon::parse($tache->date_echeance)->addDays($diffDays)->format('Y-m-d'),
                    ]);
                }
            }

            // If event cancelled, cancel non-shipped reservations
            if (($data['statut'] ?? null) === 'annule') {
                LogReservation::query()
                    ->where('evenement_id', $evenement->id)
                    ->where('statut', 'reserve')
                    ->update(['statut' => 'annule']);
            }
        });

        return response()->json(['data' => $evenement->fresh(['client', 'lieu', 'responsable:id,name', 'taches'])]);
    }

    // --- MODELES DE RETROPLANNING ---
    public function modelesIndex(): JsonResponse
    {
        return response()->json(['data' => PrjPlanningModele::query()->with('taches')->where('actif', true)->get()]);
    }

    public function modelesStore(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'type_evenement' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'taches' => ['required', 'array', 'min:1'],
            'taches.*.titre' => ['required', 'string', 'max:255'],
            'taches.*.decalage_jours' => ['required', 'integer'],
            'taches.*.duree_jours' => ['nullable', 'integer', 'min:1'],
            'taches.*.priorite' => ['nullable', Rule::in(['basse', 'normale', 'haute'])],
        ]);

        $modele = DB::transaction(function () use ($data) {
            $modele = PrjPlanningModele::create([
                'nom' => $data['nom'],
                'type_evenement' => $data['type_evenement'] ?? 'Général',
                'description' => $data['description'] ?? null,
            ]);

            foreach ($data['taches'] as $idx => $t) {
                $modele->taches()->create([
                    'titre' => $t['titre'],
                    'decalage_jours' => $t['decalage_jours'],
                    'duree_jours' => $t['duree_jours'] ?? 1,
                    'priorite' => $t['priorite'] ?? 'normale',
                    'ordre' => $idx + 1,
                ]);
            }

            return $modele->load('taches');
        });

        return response()->json(['data' => $modele], 201);
    }

    public function genererPlanning(Request $request, PrjEvenement $evenement): JsonResponse
    {
        if (! $request->user()?->hasRole('admin', 'direction', 'utilisateur')) {
            abort(403, 'Accès refusé.');
        }
        if ($evenement->statut === 'cloture') {
            return response()->json(['message' => 'Événement clôturé en lecture seule.'], 422);
        }

        $data = $request->validate([
            'modele_id' => ['required', 'exists:prj_planning_modeles,id'],
            'responsable_id' => ['nullable', 'exists:users,id'],
        ]);

        $modele = PrjPlanningModele::query()->findOrFail($data['modele_id']);
        $taches = $this->planningService->genererDepuisModele(
            $evenement,
            $modele,
            (int) ($data['responsable_id'] ?? $evenement->responsable_id),
        );

        return response()->json(['data' => $taches], 201);
    }

    // --- TACHES & DEPENDANCES ---
    public function tachesIndex(Request $request): JsonResponse
    {
        $query = PrjTache::query()->with(['evenement:id,reference,nom,date_debut', 'responsable:id,name', 'prerequis:id,titre,statut']);
        if ($eventId = $request->input('evenement_id')) {
            $query->where('evenement_id', $eventId);
        }

        $today = Carbon::today()->format('Y-m-d');
        $taches = $query->orderBy('date_debut')->get()->map(function (PrjTache $t) use ($today) {
            $arr = $t->toArray();
            $arr['en_retard'] = $t->statut !== 'terminee' && $t->date_echeance->format('Y-m-d') < $today;

            return $arr;
        });

        return response()->json(['data' => $taches]);
    }

    public function tachesStore(Request $request): JsonResponse
    {
        if (! $request->user()?->hasRole('admin', 'direction', 'utilisateur')) {
            abort(403, 'Accès refusé.');
        }
        $data = $request->validate([
            'evenement_id' => ['required', 'exists:prj_evenements,id'],
            'responsable_id' => ['required', 'exists:users,id'],
            'depend_de_tache_id' => ['nullable', 'exists:prj_taches,id'],
            'titre' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'date_debut' => ['required', 'date'],
            'date_echeance' => ['required', 'date', 'after_or_equal:date_debut'],
            'priorite' => ['nullable', Rule::in(['basse', 'normale', 'haute'])],
            'statut' => ['nullable', Rule::in(['a_faire', 'en_cours', 'terminee', 'bloquee'])],
        ]);

        $evenement = PrjEvenement::query()->findOrFail($data['evenement_id']);
        if ($evenement->statut === 'cloture') {
            return response()->json(['message' => 'Événement clôturé en lecture seule.'], 422);
        }

        $statut = $this->planningService->verifierDependanceEtStatut(
            null,
            (int) $data['evenement_id'],
            $data['depend_de_tache_id'] ?? null,
            $data['statut'] ?? 'a_faire',
        );

        $duree = max(1, Carbon::parse($data['date_debut'])->diffInDays(Carbon::parse($data['date_echeance'])) + 1);
        $data['duree_jours'] = $duree;
        $data['statut'] = $statut;

        $tache = PrjTache::create($data)->load(['responsable:id,name', 'prerequis:id,titre,statut']);

        return response()->json(['data' => $tache], 201);
    }

    public function tachesUpdate(Request $request, PrjTache $tache): JsonResponse
    {
        if (! $request->user()?->hasRole('admin', 'direction', 'utilisateur')) {
            abort(403, 'Accès refusé.');
        }
        if ($tache->evenement?->statut === 'cloture') {
            return response()->json(['message' => 'Événement clôturé en lecture seule.'], 422);
        }

        $data = $request->validate([
            'responsable_id' => ['sometimes', 'exists:users,id'],
            'depend_de_tache_id' => ['nullable', 'exists:prj_taches,id'],
            'titre' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'date_debut' => ['sometimes', 'date'],
            'date_echeance' => ['sometimes', 'date'],
            'priorite' => ['sometimes', Rule::in(['basse', 'normale', 'haute'])],
            'statut' => ['sometimes', Rule::in(['a_faire', 'en_cours', 'terminee', 'bloquee'])],
        ]);

        $dateDebut = Carbon::parse($data['date_debut'] ?? $tache->date_debut);
        $dateEcheance = Carbon::parse($data['date_echeance'] ?? $tache->date_echeance);
        if ($dateEcheance->lt($dateDebut)) {
            return response()->json(['message' => "L'échéance ne peut pas être antérieure à la date de début."], 422);
        }

        $prerequisId = array_key_exists('depend_de_tache_id', $data)
            ? $data['depend_de_tache_id']
            : $tache->depend_de_tache_id;

        $statut = $this->planningService->verifierDependanceEtStatut(
            $tache,
            (int) $tache->evenement_id,
            $prerequisId ? (int) $prerequisId : null,
            $data['statut'] ?? $tache->statut,
        );

        $data['statut'] = $statut;
        $data['duree_jours'] = max(1, $dateDebut->diffInDays($dateEcheance) + 1);

        $tache->update($data);
        $this->planningService->recalculerDependantes($tache->fresh());

        return response()->json(['data' => $tache->fresh(['responsable:id,name', 'prerequis:id,titre,statut'])]);
    }

    public function tachesDestroy(Request $request, PrjTache $tache): JsonResponse
    {
        if (! $request->user()?->hasRole('admin', 'direction', 'utilisateur')) {
            abort(403, 'Accès refusé.');
        }
        if ($tache->evenement?->statut === 'cloture') {
            return response()->json(['message' => 'Événement clôturé en lecture seule.'], 422);
        }

        $depCount = $tache->dependances()->count();
        $tache->delete();

        return response()->json([
            'message' => $depCount > 0
                ? "Tâche supprimée ({$depCount} tâche(s) dépendante(s) détachée(s))."
                : 'Tâche supprimée.',
        ]);
    }
}
