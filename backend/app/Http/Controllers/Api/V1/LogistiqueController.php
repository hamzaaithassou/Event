<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\LogIncident;
use App\Models\LogReservation;
use App\Models\PrjEvenement;
use App\Models\RefPrestation;
use App\Services\DisponibiliteService;
use App\Services\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LogistiqueController extends Controller
{
    public function __construct(
        private readonly DisponibiliteService $disponibiliteService,
        private readonly ReservationService $reservationService,
    ) {}

    private function ensureWriteAccess(Request $request): void
    {
        if (! $request->user()?->hasRole('logisticien', 'admin')) {
            abort(403, 'Accès refusé : seuls le logisticien et l’administrateur peuvent modifier le parc matériel.');
        }
    }

    private function ensureReadAccess(Request $request): void
    {
        if (! $request->user()?->hasRole('logisticien', 'admin', 'commercial', 'responsable_commercial', 'chef_projet')) {
            abort(403, 'Accès refusé sur le module M3.');
        }
    }

    public function disponibilites(Request $request): JsonResponse
    {
        $this->ensureReadAccess($request);
        $data = $request->validate([
            'du' => ['required', 'date'],
            'au' => ['required', 'date', 'after_or_equal:du'],
        ]);

        return response()->json([
            'du' => $data['du'],
            'au' => $data['au'],
            'data' => $this->disponibiliteService->getDisponibilites($data['du'], $data['au']),
        ]);
    }

    public function reservationsIndex(Request $request): JsonResponse
    {
        $this->ensureReadAccess($request);
        $query = LogReservation::query()->with(['evenement:id,reference,nom,date_montage,date_demontage', 'prestation']);
        if ($eventId = $request->input('evenement_id')) {
            $query->where('evenement_id', $eventId);
        }

        return response()->json(['data' => $query->orderByDesc('id')->get()]);
    }

    public function reservationsStore(Request $request): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $data = $request->validate([
            'evenement_id' => ['required', 'exists:prj_evenements,id'],
            'prestation_id' => ['required', 'exists:ref_prestations,id'],
            'quantite' => ['required', 'integer', 'min:1'],
        ]);

        $reservation = $this->reservationService->reserver(
            (int) $data['evenement_id'],
            (int) $data['prestation_id'],
            (int) $data['quantite'],
        );

        return response()->json(['data' => $reservation->load(['evenement', 'prestation'])], 201);
    }

    public function reservationsUpdate(Request $request, LogReservation $reservation): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $data = $request->validate(['quantite' => ['required', 'integer', 'min:1']]);

        return response()->json(['data' => $this->reservationService->modifierQuantite($reservation, (int) $data['quantite'])]);
    }

    public function reservationsAnnuler(Request $request, LogReservation $reservation): JsonResponse
    {
        $this->ensureWriteAccess($request);

        return response()->json(['data' => $this->reservationService->annuler($reservation)]);
    }

    public function reservationsSortie(Request $request, LogReservation $reservation): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $data = $request->validate(['quantite' => ['required', 'integer', 'min:1']]);

        return response()->json(['data' => $this->reservationService->enregistrerSortie($reservation, (int) $data['quantite'])]);
    }

    public function reservationsRetour(Request $request, LogReservation $reservation): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $data = $request->validate(['quantite' => ['required', 'integer', 'min:1']]);

        return response()->json(['data' => $this->reservationService->enregistrerRetour($reservation, (int) $data['quantite'])]);
    }

    // --- INCIDENTS ---
    public function incidentsIndex(Request $request): JsonResponse
    {
        $this->ensureReadAccess($request);

        return response()->json([
            'data' => LogIncident::query()->with(['evenement:id,reference,nom', 'prestation'])->orderByDesc('id')->get(),
        ]);
    }

    public function incidentsStore(Request $request): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $data = $request->validate([
            'evenement_id' => ['required', 'exists:prj_evenements,id'],
            'prestation_id' => ['required', 'exists:ref_prestations,id'],
            'type' => ['required', Rule::in(['casse', 'perte'])],
            'quantite' => ['required', 'integer', 'min:1'],
            'cout' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],
        ]);

        $prestation = RefPrestation::query()->findOrFail($data['prestation_id']);
        if ($prestation->type !== 'materiel') {
            return response()->json(['message' => 'Seules les prestations de type matériel peuvent faire l’objet d’un incident.'], 422);
        }

        $incident = DB::transaction(function () use ($data) {
            $incident = LogIncident::create([
                ...$data,
                'statut' => 'ouvert',
            ]);

            if ((float) $data['cout'] > 0) {
                PrjEvenement::query()->whereKey($data['evenement_id'])->increment('cout_reel', (float) $data['cout']);
            }

            return $incident->load(['evenement:id,reference,nom,cout_reel', 'prestation']);
        });

        return response()->json(['data' => $incident], 201);
    }

    public function incidentsCloturer(Request $request, LogIncident $incident): JsonResponse
    {
        $this->ensureWriteAccess($request);

        $incident = DB::transaction(function () use ($incident) {
            $incident = LogIncident::query()->whereKey($incident->id)->lockForUpdate()->firstOrFail();

            if ($incident->type === 'casse' && $incident->statut === 'en_reparation') {
                $incident->update(['statut' => 'repare']);
            } elseif ($incident->type === 'perte' && $incident->statut === 'ouvert') {
                $incident->update(['statut' => 'perdu']);
            } else {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'statut' => ['Une casse doit etre en reparation avant sa cloture. Une perte ouverte peut etre confirmee comme definitive.'],
                ]);
            }

            return $incident->fresh(['evenement', 'prestation']);
        });

        return response()->json(['data' => $incident]);
    }

    public function incidentsReparation(Request $request, LogIncident $incident): JsonResponse
    {
        $this->ensureWriteAccess($request);

        $incident = DB::transaction(function () use ($incident) {
            $incident = LogIncident::query()->whereKey($incident->id)->lockForUpdate()->firstOrFail();

            if ($incident->type !== 'casse' || $incident->statut !== 'ouvert') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'statut' => ['Seule une casse ouverte peut passer en reparation.'],
                ]);
            }

            $incident->update(['statut' => 'en_reparation']);

            return $incident->fresh(['evenement', 'prestation']);
        });

        return response()->json(['data' => $incident]);
    }
}
