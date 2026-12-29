<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PrjEvenement;
use App\Models\PrjSession;
use App\Models\RefSalle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SessionSalleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = PrjSession::query()->with(['evenement:id,reference,nom,date_debut,date_fin', 'salle.lieu']);
        if ($eventId = $request->input('evenement_id')) {
            $query->where('evenement_id', $eventId);
        }

        return response()->json(['data' => $query->orderBy('date_session')->orderBy('heure_debut')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! $request->user()?->hasRole('admin', 'chef_projet', 'logisticien')) {
            abort(403, 'Accès refusé pour la gestion des sessions M5.');
        }

        $data = $this->validateSession($request);

        return response()->json([
            'data' => PrjSession::create($data)->load(['evenement:id,reference,nom', 'salle.lieu']),
        ], 201);
    }

    public function update(Request $request, PrjSession $session): JsonResponse
    {
        if (! $request->user()?->hasRole('admin', 'chef_projet', 'logisticien')) {
            abort(403, 'Accès refusé pour la gestion des sessions M5.');
        }

        $data = $this->validateSession($request, $session);
        $session->update($data);

        return response()->json([
            'data' => $session->fresh(['evenement:id,reference,nom', 'salle.lieu']),
        ]);
    }

    public function destroy(Request $request, PrjSession $session): JsonResponse
    {
        if (! $request->user()?->hasRole('admin', 'chef_projet')) {
            abort(403, 'Accès refusé.');
        }

        $session->delete();

        return response()->json(['message' => 'Session supprimée.']);
    }

    private function validateSession(Request $request, ?PrjSession $existing = null): array
    {
        $data = $request->validate([
            'evenement_id' => ['required', 'exists:prj_evenements,id'],
            'salle_id' => ['nullable', 'exists:ref_salles,id'],
            'nom' => ['required', 'string', 'max:255'],
            'date_session' => ['required', 'date'],
            'heure_debut' => ['required', 'date_format:H:i'],
            'heure_fin' => ['required', 'date_format:H:i', 'after:heure_debut'],
            'type_session' => ['required', Rule::in(['pleniere', 'atelier', 'diner', 'autre'])],
            'nb_participants_prevu' => ['required', 'integer', 'min:0'],
            'configuration' => ['nullable', Rule::in(['theatre', 'classe', 'cocktail', 'banquet', 'atelier'])],
        ]);

        $evenement = PrjEvenement::query()->findOrFail($data['evenement_id']);
        $eventDebut = $evenement->date_debut->format('Y-m-d');
        $eventFin = $evenement->date_fin->format('Y-m-d');

        if ($data['date_session'] < $eventDebut || $data['date_session'] > $eventFin) {
            abort(422, "La session doit se tenir dans les dates de l'événement ({$eventDebut} au {$eventFin}).");
        }

        $data['capacite_max'] = null;

        if (! empty($data['salle_id'])) {
            $salle = RefSalle::query()->findOrFail($data['salle_id']);
            if (! $salle->actif) {
                abort(422, 'Cette salle est désactivée dans le référentiel M0.');
            }

            // Right-open interval overlap: A.start < B.end AND B.start < A.end
            $conflict = PrjSession::query()
                ->where('salle_id', $salle->id)
                ->where('date_session', $data['date_session'])
                ->where('heure_debut', '<', $data['heure_fin'] . ':00')
                ->where('heure_fin', '>', $data['heure_debut'] . ':00')
                ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))
                ->first();

            if ($conflict) {
                abort(422, "Conflit d'occupation : la salle « {$salle->nom} » est déjà prise par « {$conflict->nom} » ({$conflict->heure_debut}-{$conflict->heure_fin}).");
            }

            if (! empty($data['configuration'])) {
                $capacite = $salle->capacityForConfiguration($data['configuration']);
                $data['capacite_max'] = $capacite;

                if ($data['nb_participants_prevu'] > $capacite) {
                    abort(422, "Capacité dépassée : la salle « {$salle->nom} » en configuration {$data['configuration']} accueille {$capacite} participants max (prévu : {$data['nb_participants_prevu']}).");
                }
            }
        }

        return $data;
    }
}
