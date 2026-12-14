<?php

namespace App\Services;

use App\Models\PrjEvenement;
use App\Models\PrjPlanningModele;
use App\Models\PrjTache;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlanningService
{
    /**
     * Generate dated retroplanning tasks from a reusable template.
     */
    public function genererDepuisModele(
        PrjEvenement $evenement,
        PrjPlanningModele $modele,
        int $responsableId,
    ): Collection {
        $dateEvent = Carbon::parse($evenement->date_debut);

        return DB::transaction(function () use ($evenement, $modele, $responsableId, $dateEvent) {
            $created = collect();
            $modele->loadMissing('taches');

            foreach ($modele->taches as $tpl) {
                $debut = $dateEvent->copy()->addDays($tpl->decalage_jours);
                $duree = max(1, (int) $tpl->duree_jours);
                $echeance = $debut->copy()->addDays($duree - 1);

                $created->push(PrjTache::create([
                    'evenement_id' => $evenement->id,
                    'responsable_id' => $responsableId,
                    'titre' => $tpl->titre,
                    'description' => $tpl->description,
                    'date_debut' => $debut->format('Y-m-d'),
                    'date_echeance' => $echeance->format('Y-m-d'),
                    'duree_jours' => $duree,
                    'priorite' => $tpl->priorite,
                    'statut' => 'a_faire',
                    'generee_par_modele' => true,
                ]));
            }

            if ($evenement->statut === 'a_preparer') {
                $evenement->update(['statut' => 'en_preparation']);
            }

            return $created;
        });
    }

    /**
     * Prevent circular dependencies and enforce blocking when prerequisite is incomplete.
     */
    public function verifierDependanceEtStatut(
        ?PrjTache $tache,
        int $evenementId,
        ?int $prerequisId,
        string $nouveauStatut,
    ): string {
        if ($prerequisId !== null) {
            $prerequis = PrjTache::query()->findOrFail($prerequisId);

            if ((int) $prerequis->evenement_id !== $evenementId) {
                throw ValidationException::withMessages([
                    'depend_de_tache_id' => ['Le prérequis doit appartenir au même événement.'],
                ]);
            }

            if ($tache !== null) {
                if ((int) $tache->id === $prerequisId) {
                    throw ValidationException::withMessages([
                        'depend_de_tache_id' => ['Une tâche ne peut pas dépendre d’elle-même.'],
                    ]);
                }

                // Walk ancestors to detect circular chain
                $cursor = $prerequis;
                $visited = [$tache->id];
                while ($cursor && $cursor->depend_de_tache_id) {
                    if (in_array((int) $cursor->depend_de_tache_id, $visited, true)) {
                        throw ValidationException::withMessages([
                            'depend_de_tache_id' => ['Dépendance circulaire détectée entre les tâches.'],
                        ]);
                    }
                    $visited[] = (int) $cursor->id;
                    $cursor = PrjTache::query()->find($cursor->depend_de_tache_id);
                }
            }

            if ($prerequis->statut !== 'terminee' && in_array($nouveauStatut, ['en_cours', 'terminee'], true)) {
                throw ValidationException::withMessages([
                    'statut' => ["Tâche bloquée : le prérequis « {$prerequis->titre} » doit d'abord être terminé."],
                ]);
            }

            if ($prerequis->statut !== 'terminee' && $nouveauStatut === 'a_faire') {
                return 'bloquee';
            }
        }

        return $nouveauStatut;
    }

    /**
     * Shift dependent tasks forward when a prerequisite task's deadline is pushed out.
     */
    public function recalculerDependantes(PrjTache $tache): void
    {
        $dependances = PrjTache::query()->where('depend_de_tache_id', $tache->id)->get();
        foreach ($dependances as $dep) {
            $minStart = Carbon::parse($tache->date_echeance)->addDay();
            if (Carbon::parse($dep->date_debut)->lt($minStart)) {
                $duree = max(1, (int) $dep->duree_jours);
                $dep->update([
                    'date_debut' => $minStart->format('Y-m-d'),
                    'date_echeance' => $minStart->copy()->addDays($duree - 1)->format('Y-m-d'),
                ]);
                $this->recalculerDependantes($dep);
            }

            if ($tache->statut === 'terminee' && $dep->statut === 'bloquee') {
                $dep->update(['statut' => 'a_faire']);
            }
        }
    }
}
