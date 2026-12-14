<?php

namespace App\Services;

use App\Models\ComDevis;
use App\Models\ComDevisLigne;
use App\Models\ComDevisVersion;
use App\Models\ComHistoriqueStatut;
use App\Models\ComRemise;
use App\Models\ErpParametre;
use App\Models\PrjEvenement;
use App\Models\RefPackage;
use App\Models\RefPrestation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DevisService
{
    public function __construct(private readonly ReservationService $reservationService) {}

    public function buildLineData(array $inputLine): array
    {
        $quantite = (int) ($inputLine['quantite'] ?? 0);
        if ($quantite <= 0) {
            throw ValidationException::withMessages([
                'lignes' => ['La quantité de chaque ligne doit être strictement positive.'],
            ]);
        }

        $remiseLigne = max(0, (float) ($inputLine['remise_montant'] ?? 0));

        if (! empty($inputLine['prestation_id'])) {
            $prestation = RefPrestation::query()->findOrFail($inputLine['prestation_id']);
            if (! $prestation->actif) {
                throw ValidationException::withMessages([
                    'lignes' => ["La prestation {$prestation->designation} est inactive."],
                ]);
            }

            $prixVente = isset($inputLine['prix_vente_unitaire'])
                ? max(0, (float) $inputLine['prix_vente_unitaire'])
                : (float) $prestation->prix_vente;
            $coutEstime = (float) $prestation->cout_estime;
            $totalLigne = max(0, round(($quantite * $prixVente) - $remiseLigne, 2));

            return [
                'prestation_id' => $prestation->id,
                'package_id' => null,
                'libelle_snapshot' => $prestation->designation,
                'type_snapshot' => $prestation->type,
                'unite_snapshot' => $prestation->unite,
                'quantite' => $quantite,
                'prix_vente_unitaire' => $prixVente,
                'cout_unitaire_estime' => $coutEstime,
                'cout_manquant' => $coutEstime <= 0,
                'remise_montant' => $remiseLigne,
                'total_ligne' => $totalLigne,
            ];
        }

        if (! empty($inputLine['package_id'])) {
            $package = RefPackage::query()->with('prestations')->findOrFail($inputLine['package_id']);
            if (! $package->actif) {
                throw ValidationException::withMessages([
                    'lignes' => ["Le package {$package->nom} est inactif."],
                ]);
            }

            $prixVente = isset($inputLine['prix_vente_unitaire'])
                ? max(0, (float) $inputLine['prix_vente_unitaire'])
                : (float) $package->prix_package;

            $coutEstime = (float) $package->prestations->sum(
                fn (RefPrestation $p) => (float) $p->cout_estime * (int) $p->pivot->quantite
            );
            $totalLigne = max(0, round(($quantite * $prixVente) - $remiseLigne, 2));

            return [
                'prestation_id' => null,
                'package_id' => $package->id,
                'libelle_snapshot' => "Package : {$package->nom}",
                'type_snapshot' => 'package',
                'unite_snapshot' => 'forfait',
                'quantite' => $quantite,
                'prix_vente_unitaire' => $prixVente,
                'cout_unitaire_estime' => $coutEstime,
                'cout_manquant' => $coutEstime <= 0,
                'remise_montant' => $remiseLigne,
                'total_ligne' => $totalLigne,
            ];
        }

        throw ValidationException::withMessages([
            'lignes' => ['Chaque ligne doit référencer une prestation ou un package du catalogue M0.'],
        ]);
    }

    public function recalculerVersion(ComDevisVersion $version, ComDevis $devis): ComDevisVersion
    {
        $lignes = $version->lignes()->get();
        $brutHt = (float) $lignes->sum('total_ligne');
        $coutEstime = (float) $lignes->sum(fn (ComDevisLigne $l) => $l->quantite * (float) $l->cout_unitaire_estime);

        $remiseGlobale = 0.0;
        $remisesValides = $version->remises()
            ->whereIn('statut_validation', ['auto_approuvee', 'approuvee'])
            ->get();

        if ($remisesValides->isNotEmpty()) {
            $derniere = $remisesValides->first();
            $remiseGlobale = $derniere->type_remise === 'pourcentage'
                ? round($brutHt * ((float) $derniere->valeur / 100), 2)
                : (float) $derniere->valeur;
        }

        $totalHt = max(0, round($brutHt - $remiseGlobale, 2));
        $tauxTva = (float) $devis->taux_tva;
        $totalTva = round($totalHt * ($tauxTva / 100), 2);
        $totalTtc = round($totalHt + $totalTva, 2);
        $marge = round($totalHt - $coutEstime, 2);
        $tauxMarge = $totalHt > 0 ? round(($marge / $totalHt) * 100, 2) : 0.0;

        $version->update([
            'total_ht' => $totalHt,
            'total_tva' => $totalTva,
            'total_ttc' => $totalTtc,
            'cout_estime' => round($coutEstime, 2),
            'marge' => $marge,
            'taux_marge' => $tauxMarge,
        ]);

        $devis->update([
            'version_courante_id' => $version->id,
            'total_ht' => $totalHt,
            'total_tva' => $totalTva,
            'total_ttc' => $totalTtc,
            'cout_estime' => round($coutEstime, 2),
            'marge' => $marge,
            'taux_marge' => $tauxMarge,
        ]);

        return $version->fresh('lignes', 'remises');
    }

    public function appliquerRemise(
        ComDevis $devis,
        User $user,
        string $typeRemise,
        float $valeur,
        ?string $commentaire = null,
    ): array {
        if (in_array($devis->statut, ['accepte', 'refuse', 'expire', 'converti'], true)) {
            throw ValidationException::withMessages([
                'statut' => ['Impossible de modifier les remises sur un devis figé.'],
            ]);
        }

        if ($valeur < 0) {
            throw ValidationException::withMessages(['valeur' => ['La remise doit être positive.']]);
        }

        $version = $devis->versionCourante()->with('lignes')->firstOrFail();
        $brutHt = (float) $version->lignes->sum('total_ligne');
        $montantCalcule = $typeRemise === 'pourcentage'
            ? round($brutHt * ($valeur / 100), 2)
            : round($valeur, 2);

        if ($montantCalcule > $brutHt) {
            throw ValidationException::withMessages([
                'valeur' => ['Une remise ne peut pas rendre le montant net négatif.'],
            ]);
        }

        $totalApresRemise = $brutHt - $montantCalcule;
        $coutEstime = (float) $version->cout_estime;
        $margeApres = $totalApresRemise - $coutEstime;
        $tauxMargeApres = $totalApresRemise > 0 ? ($margeApres / $totalApresRemise) * 100 : 0.0;
        $pourcentEquiv = $brutHt > 0 ? ($montantCalcule / $brutHt) * 100 : 0.0;

        $seuilRemise = (float) ErpParametre::getValue('seuil_remise_pourcent', 10);
        $margeMin = (float) ErpParametre::getValue('marge_minimale_pourcent', 15);
        $needsValidation = ($pourcentEquiv > $seuilRemise) || ($tauxMargeApres < $margeMin);

        return DB::transaction(function () use ($devis, $version, $user, $typeRemise, $valeur, $montantCalcule, $commentaire, $needsValidation) {
            $remise = ComRemise::create([
                'version_id' => $version->id,
                'type_remise' => $typeRemise,
                'valeur' => $valeur,
                'montant_calcule' => $montantCalcule,
                'statut_validation' => $needsValidation ? 'en_attente' : 'auto_approuvee',
                'demandeur_id' => $user->id,
                'commentaire' => $commentaire,
            ]);

            if ($needsValidation) {
                $ancien = $devis->statut;
                $devis->update(['statut' => 'en_attente_validation']);
                ComHistoriqueStatut::create([
                    'devis_id' => $devis->id,
                    'ancien_statut' => $ancien,
                    'nouveau_statut' => 'en_attente_validation',
                    'auteur_id' => $user->id,
                    'commentaire' => 'Remise dépassant le seuil autorisé ou marge sous le minimum.',
                ]);
            } else {
                $version->update([
                    'remise_globale_type' => $typeRemise,
                    'remise_globale_valeur' => $valeur,
                ]);
                $this->recalculerVersion($version, $devis);
            }

            return [
                'remise' => $remise,
                'needs_validation' => $needsValidation,
                'devis' => $devis->fresh(['versionCourante.lignes', 'versionCourante.remises']),
            ];
        });
    }

    public function convertirEnEvenement(ComDevis $devis, User $user): PrjEvenement
    {
        if ($devis->evenement_id !== null || $devis->statut === 'converti') {
            throw ValidationException::withMessages([
                'statut' => ['Ce devis a déjà été converti en événement.'],
            ]);
        }

        if ($devis->statut !== 'accepte') {
            throw ValidationException::withMessages([
                'statut' => ['Seul un devis accepté par le client peut être converti en événement.'],
            ]);
        }

        return DB::transaction(function () use ($devis, $user) {
            $dateDebut = ($devis->date_debut_souhaitee ?? Carbon::now()->addDays(30))->format('Y-m-d');
            $dateFin = ($devis->date_fin_souhaitee ?? Carbon::parse($dateDebut))->format('Y-m-d');
            $dateMontage = Carbon::parse($dateDebut)->subDay()->format('Y-m-d');
            $dateDemontage = Carbon::parse($dateFin)->addDay()->format('Y-m-d');

            $reference = 'EVT-' . date('Y') . '-' . str_pad((string) (PrjEvenement::query()->max('id') + 1), 4, '0', STR_PAD_LEFT);

            $evenement = PrjEvenement::create([
                'reference' => $reference,
                'nom' => $devis->intitule,
                'type_evenement' => $devis->type_evenement,
                'client_id' => $devis->client_id,
                'lieu_id' => $devis->lieu_id,
                'responsable_id' => $user->id,
                'date_montage' => $dateMontage,
                'date_debut' => $dateDebut,
                'date_fin' => $dateFin,
                'date_demontage' => $dateDemontage,
                'budget_prevu' => $devis->cout_estime,
                'cout_reel' => 0,
                'statut' => 'a_preparer',
                'notes' => "Créé automatiquement depuis le devis {$devis->numero}.",
            ]);

            $version = $devis->versionCourante()->with('lignes')->first();
            if ($version) {
                $materielNeeded = [];
                foreach ($version->lignes as $ligne) {
                    if ($ligne->prestation_id && $ligne->type_snapshot === 'materiel') {
                        $materielNeeded[$ligne->prestation_id] = ($materielNeeded[$ligne->prestation_id] ?? 0) + $ligne->quantite;
                    } elseif ($ligne->package_id) {
                        $package = RefPackage::query()->with('prestations')->find($ligne->package_id);
                        if ($package) {
                            foreach ($package->prestations as $p) {
                                if ($p->type === 'materiel') {
                                    $qty = $ligne->quantite * (int) $p->pivot->quantite;
                                    $materielNeeded[$p->id] = ($materielNeeded[$p->id] ?? 0) + $qty;
                                }
                            }
                        }
                    }
                }

                foreach ($materielNeeded as $prestationId => $quantite) {
                    $this->reservationService->reserver($evenement->id, $prestationId, $quantite);
                }
            }

            $devis->update([
                'statut' => 'converti',
                'evenement_id' => $evenement->id,
            ]);

            ComHistoriqueStatut::create([
                'devis_id' => $devis->id,
                'ancien_statut' => 'accepte',
                'nouveau_statut' => 'converti',
                'auteur_id' => $user->id,
                'commentaire' => "Converti en événement {$evenement->reference} avec réservations matériel M3.",
            ]);

            return $evenement->fresh(['client', 'lieu', 'responsable', 'reservations.prestation']);
        });
    }
}
