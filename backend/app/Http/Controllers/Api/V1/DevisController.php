<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ComDevis;
use App\Models\ComDevisLigne;
use App\Models\ComDevisVersion;
use App\Models\ComHistoriqueStatut;
use App\Models\ComRemise;
use App\Services\DevisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DevisController extends Controller
{
    public function __construct(private readonly DevisService $devisService) {}

    private function ensureCommercialOrRead(Request $request, bool $write = false): void
    {
        $roles = $write
            ? ['admin', 'commercial', 'responsable_commercial']
            : ['admin', 'commercial', 'responsable_commercial', 'chef_projet', 'direction'];

        if (! $request->user()?->hasRole(...$roles)) {
            abort(403, 'Accès refusé sur le module Commercial M1.');
        }
    }

    public function index(Request $request): JsonResponse
    {
        $this->ensureCommercialOrRead($request, false);

        $query = ComDevis::query()->with(['client', 'lieu', 'commercial:id,name,email', 'evenement:id,reference,nom,statut']);
        if ($statut = $request->input('statut')) {
            $query->where('statut', $statut);
        }
        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('numero', 'like', "%{$search}%")
                    ->orWhere('intitule', 'like', "%{$search}%");
            });
        }

        return response()->json(['data' => $query->orderByDesc('id')->get()]);
    }

    public function show(Request $request, ComDevis $devis): JsonResponse
    {
        $this->ensureCommercialOrRead($request, false);

        return response()->json([
            'data' => $devis->load([
                'client',
                'lieu',
                'commercial:id,name,email',
                'evenement:id,reference,nom,statut',
                'versionCourante.lignes',
                'versionCourante.remises.demandeur:id,name',
                'versionCourante.remises.validateur:id,name',
                'versions.auteur:id,name',
                'versions.lignes',
                'historiqueStatuts.auteur:id,name',
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureCommercialOrRead($request, true);

        $data = $request->validate([
            'intitule' => ['required', 'string', 'max:255'],
            'type_evenement' => ['nullable', 'string', 'max:100'],
            'client_id' => ['required', 'exists:ref_clients,id'],
            'lieu_id' => ['nullable', 'exists:ref_lieux,id'],
            'date_validite' => ['required', 'date', 'after_or_equal:today'],
            'date_debut_souhaitee' => ['nullable', 'date'],
            'date_fin_souhaitee' => ['nullable', 'date', 'after_or_equal:date_debut_souhaitee'],
            'taux_tva' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'conditions_paiement' => ['nullable', 'string'],
            'lignes' => ['required', 'array', 'min:1'],
            'lignes.*.prestation_id' => ['nullable', 'integer'],
            'lignes.*.package_id' => ['nullable', 'integer'],
            'lignes.*.quantite' => ['required', 'integer', 'min:1'],
            'lignes.*.prix_vente_unitaire' => ['nullable', 'numeric', 'min:0'],
            'lignes.*.remise_montant' => ['nullable', 'numeric', 'min:0'],
        ]);

        $devis = DB::transaction(function () use ($data, $request) {
            $numero = 'DEV-' . date('Y') . '-' . str_pad((string) (ComDevis::query()->max('id') + 1), 4, '0', STR_PAD_LEFT);

            $devis = ComDevis::create([
                'numero' => $numero,
                'intitule' => $data['intitule'],
                'type_evenement' => $data['type_evenement'] ?? 'Événement',
                'client_id' => $data['client_id'],
                'lieu_id' => $data['lieu_id'] ?? null,
                'commercial_id' => $request->user()->id,
                'date_creation' => now()->format('Y-m-d'),
                'date_validite' => $data['date_validite'],
                'date_debut_souhaitee' => $data['date_debut_souhaitee'] ?? null,
                'date_fin_souhaitee' => $data['date_fin_souhaitee'] ?? null,
                'statut' => 'brouillon',
                'taux_tva' => $data['taux_tva'] ?? 20.00,
                'conditions_paiement' => $data['conditions_paiement'] ?? '50% à la commande, 50% avant événement.',
            ]);

            $version = ComDevisVersion::create([
                'devis_id' => $devis->id,
                'numero_version' => 1,
                'auteur_id' => $request->user()->id,
                'motif' => 'Création initiale du devis',
                'statut_version' => 'brouillon',
            ]);

            foreach ($data['lignes'] as $inputLine) {
                $lineData = $this->devisService->buildLineData($inputLine);
                $lineData['version_id'] = $version->id;
                ComDevisLigne::create($lineData);
            }

            $this->devisService->recalculerVersion($version, $devis);

            ComHistoriqueStatut::create([
                'devis_id' => $devis->id,
                'ancien_statut' => null,
                'nouveau_statut' => 'brouillon',
                'auteur_id' => $request->user()->id,
                'commentaire' => 'Création du devis.',
            ]);

            return $devis->fresh(['client', 'lieu', 'versionCourante.lignes', 'versions', 'historiqueStatuts']);
        });

        return response()->json(['data' => $devis], 201);
    }

    public function addLigne(Request $request, ComDevis $devis): JsonResponse
    {
        $this->ensureCommercialOrRead($request, true);
        if (in_array($devis->statut, ['accepte', 'refuse', 'expire', 'converti'], true)) {
            return response()->json(['message' => 'Ce devis est figé et ne peut plus être modifié.'], 422);
        }

        $inputLine = $request->validate([
            'prestation_id' => ['nullable', 'integer'],
            'package_id' => ['nullable', 'integer'],
            'quantite' => ['required', 'integer', 'min:1'],
            'prix_vente_unitaire' => ['nullable', 'numeric', 'min:0'],
            'remise_montant' => ['nullable', 'numeric', 'min:0'],
        ]);

        $version = $devis->versionCourante()->firstOrFail();
        $lineData = $this->devisService->buildLineData($inputLine);
        $lineData['version_id'] = $version->id;
        ComDevisLigne::create($lineData);
        $this->devisService->recalculerVersion($version, $devis);

        return response()->json(['data' => $devis->fresh(['versionCourante.lignes'])]);
    }

    public function createVersion(Request $request, ComDevis $devis): JsonResponse
    {
        $this->ensureCommercialOrRead($request, true);
        if (in_array($devis->statut, ['accepte', 'converti'], true)) {
            return response()->json(['message' => 'Un devis accepté ou converti est figé.'], 422);
        }

        $data = $request->validate([
            'motif' => ['nullable', 'string', 'max:255'],
            'lignes' => ['required', 'array', 'min:1'],
            'lignes.*.prestation_id' => ['nullable', 'integer'],
            'lignes.*.package_id' => ['nullable', 'integer'],
            'lignes.*.quantite' => ['required', 'integer', 'min:1'],
            'lignes.*.prix_vente_unitaire' => ['nullable', 'numeric', 'min:0'],
            'lignes.*.remise_montant' => ['nullable', 'numeric', 'min:0'],
        ]);

        $devis = DB::transaction(function () use ($devis, $data, $request) {
            $nextNum = (int) $devis->versions()->max('numero_version') + 1;
            $version = ComDevisVersion::create([
                'devis_id' => $devis->id,
                'numero_version' => $nextNum,
                'auteur_id' => $request->user()->id,
                'motif' => $data['motif'] ?? "Révision v{$nextNum}",
                'statut_version' => 'brouillon',
            ]);

            foreach ($data['lignes'] as $inputLine) {
                $lineData = $this->devisService->buildLineData($inputLine);
                $lineData['version_id'] = $version->id;
                ComDevisLigne::create($lineData);
            }

            $ancien = $devis->statut;
            $devis->update(['statut' => 'brouillon']);
            $this->devisService->recalculerVersion($version, $devis);

            if ($ancien !== 'brouillon') {
                ComHistoriqueStatut::create([
                    'devis_id' => $devis->id,
                    'ancien_statut' => $ancien,
                    'nouveau_statut' => 'brouillon',
                    'auteur_id' => $request->user()->id,
                    'commentaire' => $data['motif'] ?? "Nouvelle version v{$nextNum}",
                ]);
            }

            return $devis->fresh(['versionCourante.lignes', 'versions.lignes', 'historiqueStatuts']);
        });

        return response()->json(['data' => $devis], 201);
    }

    public function versions(Request $request, ComDevis $devis): JsonResponse
    {
        $this->ensureCommercialOrRead($request, false);

        return response()->json([
            'data' => $devis->versions()->with(['auteur:id,name', 'lignes', 'remises'])->get(),
        ]);
    }

    public function applyRemise(Request $request, ComDevis $devis): JsonResponse
    {
        $this->ensureCommercialOrRead($request, true);
        $data = $request->validate([
            'type_remise' => ['required', Rule::in(['pourcentage', 'montant'])],
            'valeur' => ['required', 'numeric', 'min:0'],
            'commentaire' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $this->devisService->appliquerRemise(
            $devis,
            $request->user(),
            $data['type_remise'],
            (float) $data['valeur'],
            $data['commentaire'] ?? null,
        );

        return response()->json($result);
    }

    public function validerRemise(Request $request, ComRemise $remise): JsonResponse
    {
        if (! $request->user()?->hasRole('responsable_commercial', 'direction', 'admin')) {
            abort(403, 'Seul un responsable commercial, la direction ou un administrateur peut valider une remise.');
        }

        $data = $request->validate([
            'decision' => ['required', Rule::in(['approuvee', 'refusee'])],
            'commentaire' => ['nullable', 'string', 'max:500'],
        ]);

        $version = $remise->version()->firstOrFail();
        $devis = $version->devis()->firstOrFail();

        DB::transaction(function () use ($remise, $version, $devis, $data, $request) {
            $remise->update([
                'statut_validation' => $data['decision'],
                'validateur_id' => $request->user()->id,
                'date_decision' => now(),
                'commentaire' => $data['commentaire'] ?? $remise->commentaire,
            ]);

            if ($data['decision'] === 'approuvee') {
                $version->update([
                    'remise_globale_type' => $remise->type_remise,
                    'remise_globale_valeur' => $remise->valeur,
                ]);
                $this->devisService->recalculerVersion($version, $devis);
                $nouveauStatut = 'pret_a_envoyer';
            } else {
                $nouveauStatut = 'brouillon';
            }

            $ancien = $devis->statut;
            $devis->update(['statut' => $nouveauStatut]);
            ComHistoriqueStatut::create([
                'devis_id' => $devis->id,
                'ancien_statut' => $ancien,
                'nouveau_statut' => $nouveauStatut,
                'auteur_id' => $request->user()->id,
                'commentaire' => "Décision remise : {$data['decision']}. " . ($data['commentaire'] ?? ''),
            ]);
        });

        return response()->json(['data' => $devis->fresh(['versionCourante.lignes', 'versionCourante.remises'])]);
    }

    public function valider(Request $request, ComDevis $devis): JsonResponse
    {
        if (! $request->user()?->hasRole('responsable_commercial', 'commercial', 'direction', 'admin')) {
            abort(403, 'Accès refusé.');
        }

        if ($devis->versionCourante?->remises()->where('statut_validation', 'en_attente')->exists()) {
            return response()->json(['message' => 'Une remise en attente doit être validée par un responsable avant envoi.'], 422);
        }

        $ancien = $devis->statut;
        $devis->update(['statut' => 'pret_a_envoyer']);
        ComHistoriqueStatut::create([
            'devis_id' => $devis->id,
            'ancien_statut' => $ancien,
            'nouveau_statut' => 'pret_a_envoyer',
            'auteur_id' => $request->user()->id,
            'commentaire' => 'Devis validé en interne, prêt à envoyer.',
        ]);

        return response()->json(['data' => $devis->fresh()]);
    }

    public function envoyer(Request $request, ComDevis $devis): JsonResponse
    {
        $this->ensureCommercialOrRead($request, true);
        if (! in_array($devis->statut, ['brouillon', 'pret_a_envoyer'], true)) {
            return response()->json(['message' => 'Ce devis ne peut pas être envoyé dans son statut actuel.'], 422);
        }
        if ($devis->versionCourante?->remises()->where('statut_validation', 'en_attente')->exists()) {
            return response()->json(['message' => 'Validation responsable requise pour la remise en attente.'], 422);
        }

        $ancien = $devis->statut;
        $devis->update([
            'statut' => 'envoye',
            'date_envoi' => now(),
        ]);
        $devis->versionCourante?->update(['statut_version' => 'envoyee']);

        ComHistoriqueStatut::create([
            'devis_id' => $devis->id,
            'ancien_statut' => $ancien,
            'nouveau_statut' => 'envoye',
            'auteur_id' => $request->user()->id,
            'commentaire' => 'Devis transmis au client.',
        ]);

        return response()->json(['data' => $devis->fresh()]);
    }

    public function updateStatut(Request $request, ComDevis $devis): JsonResponse
    {
        $this->ensureCommercialOrRead($request, true);
        $data = $request->validate([
            'statut' => ['required', Rule::in(['accepte', 'refuse', 'expire'])],
            'commentaire' => ['nullable', 'string'],
        ]);

        if (in_array($devis->statut, ['converti'], true)) {
            return response()->json(['message' => 'Un devis déjà converti ne peut plus changer de statut.'], 422);
        }

        $ancien = $devis->statut;
        $devis->update(['statut' => $data['statut']]);
        if ($data['statut'] === 'accepte') {
            $devis->versionCourante?->update(['statut_version' => 'acceptee']);
        }

        ComHistoriqueStatut::create([
            'devis_id' => $devis->id,
            'ancien_statut' => $ancien,
            'nouveau_statut' => $data['statut'],
            'auteur_id' => $request->user()->id,
            'commentaire' => $data['commentaire'] ?? null,
        ]);

        return response()->json(['data' => $devis->fresh()]);
    }

    public function pdfData(Request $request, ComDevis $devis): JsonResponse
    {
        $this->ensureCommercialOrRead($request, false);

        return response()->json([
            'agence' => [
                'nom' => 'GestEvents Agency',
                'adresse' => 'Boulevard d’Anfa, Casablanca',
                'telephone' => '+212 5 22 00 00 00',
                'email' => 'contact@gestevents.ma',
            ],
            'devis' => $devis->load(['client', 'lieu', 'commercial:id,name,email', 'versionCourante.lignes', 'versionCourante.remises']),
        ]);
    }

    public function convertir(Request $request, ComDevis $devis): JsonResponse
    {
        if (! $request->user()?->hasRole('commercial', 'responsable_commercial', 'chef_projet', 'admin')) {
            abort(403, 'Accès refusé pour la conversion en événement.');
        }

        $evenement = $this->devisService->convertirEnEvenement($devis, $request->user());

        return response()->json([
            'message' => 'Devis converti en événement et réservations matériel créées.',
            'evenement' => $evenement,
            'devis' => $devis->fresh(),
        ]);
    }
}
