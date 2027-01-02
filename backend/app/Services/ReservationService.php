<?php

namespace App\Services;

use App\Models\LogReservation;
use App\Models\PrjEvenement;
use App\Models\RefPrestation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReservationService
{
    public function __construct(private readonly DisponibiliteService $disponibiliteService) {}

    public function reserver(int $evenementId, int $prestationId, int $quantite): LogReservation
    {
        if ($quantite <= 0) {
            throw ValidationException::withMessages([
                'quantite' => ['La quantité réservée doit être strictement positive.'],
            ]);
        }

        return DB::transaction(function () use ($evenementId, $prestationId, $quantite) {
            $evenement = PrjEvenement::query()->findOrFail($evenementId);
            $prestation = RefPrestation::query()->whereKey($prestationId)->lockForUpdate()->firstOrFail();

            if ($prestation->type !== 'materiel') {
                throw ValidationException::withMessages([
                    'prestation_id' => ['Seules les prestations de type matériel peuvent être réservées.'],
                ]);
            }

            if (! $prestation->actif) {
                throw ValidationException::withMessages([
                    'prestation_id' => ['Ce matériel est désactivé dans le catalogue M0.'],
                ]);
            }

            $du = $evenement->date_montage->format('Y-m-d');
            $au = $evenement->date_demontage->format('Y-m-d');
            $disponible = $this->disponibiliteService->getDisponiblePourPrestation($prestation, $du, $au);

            if ($quantite > $disponible) {
                throw ValidationException::withMessages([
                    'quantite' => ["Stock insuffisant pour {$prestation->designation} — Disponible : {$disponible}, demandé : {$quantite}."],
                ]);
            }

            return LogReservation::create([
                'evenement_id' => $evenement->id,
                'prestation_id' => $prestation->id,
                'quantite' => $quantite,
                'quantite_sortie' => 0,
                'quantite_retournee' => 0,
                'date_debut' => $du,
                'date_fin' => $au,
                'statut' => 'reserve',
            ]);
        });
    }

    public function modifierQuantite(LogReservation $reservation, int $nouvelleQuantite): LogReservation
    {
        if ($nouvelleQuantite <= 0) {
            throw ValidationException::withMessages([
                'quantite' => ['La quantité doit être strictement positive.'],
            ]);
        }

        if ($reservation->statut === 'annule' || $reservation->statut === 'retourne') {
            throw ValidationException::withMessages([
                'statut' => ['Impossible de modifier une réservation annulée ou déjà retournée.'],
            ]);
        }

        if ($nouvelleQuantite < $reservation->quantite_sortie) {
            throw ValidationException::withMessages([
                'quantite' => ['La quantité réservée ne peut pas être inférieure à la quantité déjà sortie.'],
            ]);
        }

        return DB::transaction(function () use ($reservation, $nouvelleQuantite) {
            $prestation = RefPrestation::query()->whereKey($reservation->prestation_id)->lockForUpdate()->firstOrFail();
            $disponible = $this->disponibiliteService->getDisponiblePourPrestation(
                $prestation,
                $reservation->date_debut->format('Y-m-d'),
                $reservation->date_fin->format('Y-m-d'),
                $reservation->id,
            );

            if ($nouvelleQuantite > $disponible) {
                throw ValidationException::withMessages([
                    'quantite' => ["Disponible : {$disponible}, demandé : {$nouvelleQuantite}."],
                ]);
            }

            $statut = match (true) {
                $reservation->quantite_sortie > $reservation->quantite_retournee => 'sorti',
                $reservation->quantite_sortie > 0 && $reservation->quantite_sortie === $nouvelleQuantite => 'retourne',
                default => 'reserve',
            };

            $reservation->update(['quantite' => $nouvelleQuantite, 'statut' => $statut]);

            return $reservation->fresh(['evenement', 'prestation']);
        });
    }

    public function annuler(LogReservation $reservation): LogReservation
    {
        if ($reservation->statut === 'sorti') {
            throw ValidationException::withMessages([
                'statut' => ["Impossible d'annuler une réservation déjà sortie : enregistrez d'abord le retour."],
            ]);
        }

        if ($reservation->statut === 'annule') {
            throw ValidationException::withMessages([
                'statut' => ['Cette réservation est déjà annulée.'],
            ]);
        }

        $reservation->update(['statut' => 'annule']);

        return $reservation->fresh(['evenement', 'prestation']);
    }

    public function enregistrerSortie(LogReservation $reservation, int $quantite): LogReservation
    {
        if ($quantite <= 0) {
            throw ValidationException::withMessages(['quantite' => ['La quantité sortie doit être > 0.']]);
        }

        if ($reservation->statut === 'annule' || $reservation->statut === 'retourne') {
            throw ValidationException::withMessages(['statut' => ['Action impossible sur une réservation annulée ou retournée.']]);
        }

        $nouvelleSortie = $reservation->quantite_sortie + $quantite;
        if ($nouvelleSortie > $reservation->quantite) {
            throw ValidationException::withMessages([
                'quantite' => ["Impossible de sortir plus que la quantité réservée ({$reservation->quantite})."],
            ]);
        }

        $reservation->update([
            'quantite_sortie' => $nouvelleSortie,
            'statut' => 'sorti',
        ]);

        return $reservation->fresh(['evenement', 'prestation']);
    }

    public function enregistrerRetour(LogReservation $reservation, int $quantite): LogReservation
    {
        if ($quantite <= 0) {
            throw ValidationException::withMessages(['quantite' => ['La quantité retournée doit être > 0.']]);
        }

        if ($reservation->statut === 'annule') {
            throw ValidationException::withMessages(['statut' => ['Réservation annulée.']]);
        }

        $nouveauRetour = $reservation->quantite_retournee + $quantite;
        if ($nouveauRetour > $reservation->quantite_sortie) {
            throw ValidationException::withMessages([
                'quantite' => ["Impossible de retourner {$nouveauRetour} unités alors que {$reservation->quantite_sortie} seulement sont sorties."],
            ]);
        }

        $toutesLesSortiesSontRetournees = $nouveauRetour === $reservation->quantite_sortie;
        $touteLaReservationEstSortie = $reservation->quantite_sortie === $reservation->quantite;
        $statut = match (true) {
            ! $toutesLesSortiesSontRetournees => 'sorti',
            $touteLaReservationEstSortie => 'retourne',
            default => 'reserve',
        };

        $reservation->update([
            'quantite_retournee' => $nouveauRetour,
            'statut' => $statut,
        ]);

        return $reservation->fresh(['evenement', 'prestation']);
    }
}
