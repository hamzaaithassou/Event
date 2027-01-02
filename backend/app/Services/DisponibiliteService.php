<?php

namespace App\Services;

use App\Models\LogIncident;
use App\Models\LogReservation;
use App\Models\RefPrestation;
use Illuminate\Support\Collection;

class DisponibiliteService
{
    /**
     * Compute availability for all active equipment items over [du, au].
     */
    public function getDisponibilites(string $du, string $au): Collection
    {
        $materiels = RefPrestation::query()
            ->where('type', 'materiel')
            ->where('actif', true)
            ->orderBy('designation')
            ->get();

        $reserves = LogReservation::query()
            ->selectRaw('prestation_id, COALESCE(SUM(quantite), 0) as total_reserve')
            ->whereIn('statut', ['reserve', 'sorti'])
            ->where('date_debut', '<=', $au)
            ->where('date_fin', '>=', $du)
            ->groupBy('prestation_id')
            ->pluck('total_reserve', 'prestation_id');

        $incidents = LogIncident::query()
            ->selectRaw('prestation_id, COALESCE(SUM(quantite), 0) as total_incident')
            ->whereIn('statut', ['ouvert', 'en_reparation', 'perdu'])
            ->groupBy('prestation_id')
            ->pluck('total_incident', 'prestation_id');

        return $materiels->map(function (RefPrestation $item) use ($reserves, $incidents) {
            $parc = (int) $item->quantite_parc;
            $reserve = (int) ($reserves[$item->id] ?? 0);
            $indisponible = (int) ($incidents[$item->id] ?? 0);
            $disponible = max(0, $parc - $reserve - $indisponible);

            return [
                'prestation_id' => $item->id,
                'reference' => $item->reference,
                'designation' => $item->designation,
                'categorie' => $item->categorie,
                'etat_materiel' => $item->etat_materiel,
                'parc' => $parc,
                'reserve' => $reserve,
                'indisponible' => $indisponible,
                'disponible' => $disponible,
            ];
        })->values();
    }

    /**
     * Compute available units for a single equipment item over [du, au].
     */
    public function getDisponiblePourPrestation(
        RefPrestation $prestation,
        string $du,
        string $au,
        ?int $excludeReservationId = null,
    ): int {
        $reserveQuery = LogReservation::query()
            ->where('prestation_id', $prestation->id)
            ->whereIn('statut', ['reserve', 'sorti'])
            ->where('date_debut', '<=', $au)
            ->where('date_fin', '>=', $du);

        if ($excludeReservationId !== null) {
            $reserveQuery->where('id', '!=', $excludeReservationId);
        }

        $reserve = (int) $reserveQuery->sum('quantite');
        $incidents = (int) LogIncident::query()
            ->where('prestation_id', $prestation->id)
            ->whereIn('statut', ['ouvert', 'en_reparation', 'perdu'])
            ->sum('quantite');

        return max(0, (int) $prestation->quantite_parc - $reserve - $incidents);
    }
}
