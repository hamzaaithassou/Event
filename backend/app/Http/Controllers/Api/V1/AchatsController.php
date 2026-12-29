<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AchCommande;
use App\Models\AchDemande;
use App\Models\PrjEvenement;
use App\Models\RefFournisseur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AchatsController extends Controller
{
    private const READ_ROLES = ['admin', 'chef_projet', 'responsable_achats', 'direction'];
    private const DEMANDE_WRITE_ROLES = ['admin', 'chef_projet', 'responsable_achats'];
    private const COMMANDE_CREATE_ROLES = ['admin', 'responsable_achats', 'chef_projet'];
    private const HORS_BUDGET_VALIDATE_ROLES = ['admin', 'responsable_achats', 'direction'];

    private function ensureRole(Request $request, array $roles, string $message): void
    {
        if (! $request->user()?->hasRole(...$roles)) {
            abort(403, $message);
        }
    }

    // --- DEMANDES D'ACHAT ---
    public function demandesIndex(Request $request): JsonResponse
    {
        $this->ensureRole($request, self::READ_ROLES, 'Accès refusé au module Achats M6.');

        $query = AchDemande::query()->with(['evenement:id,reference,nom,budget_prevu,cout_reel', 'fournisseur', 'demandeur:id,name']);
        if ($eventId = $request->input('evenement_id')) {
            $query->where('evenement_id', $eventId);
        }

        return response()->json(['data' => $query->orderByDesc('id')->get()]);
    }

    public function demandesStore(Request $request): JsonResponse
    {
        $this->ensureRole($request, self::DEMANDE_WRITE_ROLES, 'Rôle non autorisé à créer une demande d’achat.');

        $data = $request->validate([
            'evenement_id' => ['required', 'exists:prj_evenements,id'],
            'fournisseur_id' => ['required', 'exists:ref_fournisseurs,id'],
            'besoin' => ['required', 'string', 'max:255'],
            'quantite' => ['required', 'integer', 'min:1'],
            'cout_estime' => ['required', 'numeric', 'min:0'],
            'commentaire' => ['nullable', 'string'],
        ]);

        $fournisseur = RefFournisseur::query()->findOrFail($data['fournisseur_id']);
        if (! $fournisseur->actif) {
            return response()->json(['message' => 'Ce fournisseur est désactivé dans le référentiel M0.'], 422);
        }

        $ref = 'DA-' . date('Y') . '-' . str_pad((string) (AchDemande::query()->max('id') + 1), 4, '0', STR_PAD_LEFT);

        $demande = AchDemande::create([
            ...$data,
            'reference' => $ref,
            'demandeur_id' => $request->user()->id,
            'statut' => 'soumise',
        ])->load(['evenement:id,reference,nom', 'fournisseur', 'demandeur:id,name']);

        return response()->json(['data' => $demande], 201);
    }

    public function demandesStatut(Request $request, AchDemande $demande): JsonResponse
    {
        $this->ensureRole($request, ['admin', 'responsable_achats', 'direction'], 'Seul le responsable achats, la direction ou un administrateur peut valider ou rejeter une demande.');

        $data = $request->validate([
            'statut' => ['required', Rule::in(['validee', 'rejetee'])],
            'commentaire' => ['nullable', 'string'],
        ]);

        $demande->update($data);

        return response()->json(['data' => $demande->fresh(['evenement', 'fournisseur', 'demandeur:id,name'])]);
    }

    // --- COMMANDES PRESTATAIRES ---
    public function commandesIndex(Request $request): JsonResponse
    {
        $this->ensureRole($request, self::READ_ROLES, 'Accès refusé au module Achats M6.');

        $query = AchCommande::query()->with([
            'evenement:id,reference,nom,budget_prevu,cout_reel',
            'fournisseur',
            'demande:id,reference,besoin',
            'createur:id,name',
            'validateur:id,name',
        ]);

        if ($eventId = $request->input('evenement_id')) {
            $query->where('evenement_id', $eventId);
        }

        return response()->json(['data' => $query->orderByDesc('id')->get()]);
    }

    public function commandesStore(Request $request): JsonResponse
    {
        $this->ensureRole($request, self::COMMANDE_CREATE_ROLES, 'Rôle non autorisé à créer une commande prestataire.');

        $data = $request->validate([
            'demande_id' => ['nullable', 'exists:ach_demandes,id'],
            'evenement_id' => ['required', 'exists:prj_evenements,id'],
            'fournisseur_id' => ['required', 'exists:ref_fournisseurs,id'],
            'objet' => ['required', 'string', 'max:255'],
            'quantite' => ['required', 'integer', 'min:1'],
            'prix_unitaire' => ['required', 'numeric', 'min:0'],
        ]);

        $fournisseur = RefFournisseur::query()->findOrFail($data['fournisseur_id']);
        if (! $fournisseur->actif) {
            return response()->json(['message' => 'Fournisseur inactif dans M0.'], 422);
        }

        $commande = DB::transaction(function () use ($data, $request) {
            $evenement = PrjEvenement::query()->whereKey($data['evenement_id'])->lockForUpdate()->firstOrFail();

            // Server-side calculation to prevent client tampering (M6-S04)
            $montantTotal = round((int) $data['quantite'] * (float) $data['prix_unitaire'], 2);

            $engages = (float) AchCommande::query()
                ->where('evenement_id', $evenement->id)
                ->whereIn('statut', ['validee', 'livree'])
                ->sum('montant_total');

            $budget = (float) $evenement->budget_prevu;
            $horsBudget = ($budget > 0 && ($engages + $montantTotal) > $budget) || ($budget <= 0 && $montantTotal > 0);

            $numero = 'CMD-' . date('Y') . '-' . str_pad((string) (AchCommande::query()->max('id') + 1), 4, '0', STR_PAD_LEFT);

            $commande = AchCommande::create([
                'numero' => $numero,
                'demande_id' => $data['demande_id'] ?? null,
                'evenement_id' => $evenement->id,
                'fournisseur_id' => $data['fournisseur_id'],
                'createur_id' => $request->user()->id,
                'objet' => $data['objet'],
                'quantite' => $data['quantite'],
                'prix_unitaire' => $data['prix_unitaire'],
                'montant_total' => $montantTotal,
                'hors_budget' => $horsBudget,
                'statut' => $horsBudget ? 'en_attente_validation' : 'validee',
                'impute_cout_reel' => ! $horsBudget,
            ]);

            if (! $horsBudget && $montantTotal > 0) {
                $evenement->increment('cout_reel', $montantTotal);
            }

            if (! empty($data['demande_id'])) {
                AchDemande::query()->whereKey($data['demande_id'])->update(['statut' => 'validee']);
            }

            return $commande->load(['evenement:id,reference,nom,budget_prevu,cout_reel', 'fournisseur', 'createur:id,name']);
        });

        return response()->json(['data' => $commande], 201);
    }

    public function commandesValiderHorsBudget(Request $request, AchCommande $commande): JsonResponse
    {
        $this->ensureRole(
            $request,
            self::HORS_BUDGET_VALIDATE_ROLES,
            'Accès refusé : rôle non habilité pour valider une commande hors budget.',
        );

        if ($commande->statut !== 'en_attente_validation') {
            return response()->json(['message' => 'Cette commande n’est pas en attente de validation.'], 422);
        }

        $data = $request->validate([
            'decision' => ['required', Rule::in(['validee', 'refusee'])],
            'commentaire_validation' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($commande, $data, $request) {
            $commandeLocked = AchCommande::query()->whereKey($commande->id)->lockForUpdate()->firstOrFail();

            $impute = $commandeLocked->impute_cout_reel;
            if ($data['decision'] === 'validee' && ! $impute) {
                PrjEvenement::query()->whereKey($commandeLocked->evenement_id)->increment('cout_reel', (float) $commandeLocked->montant_total);
                $impute = true;
            }

            $commandeLocked->update([
                'statut' => $data['decision'],
                'validateur_id' => $request->user()->id,
                'date_validation' => now(),
                'commentaire_validation' => $data['commentaire_validation'] ?? null,
                'impute_cout_reel' => $impute,
            ]);
        });

        return response()->json([
            'data' => $commande->fresh(['evenement:id,reference,nom,budget_prevu,cout_reel', 'fournisseur', 'validateur:id,name']),
        ]);
    }
}
