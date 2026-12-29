<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\RefClient;
use App\Models\RefFournisseur;
use App\Models\RefLieu;
use App\Models\RefPackage;
use App\Models\RefPrestation;
use App\Models\RefSalle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReferentielController extends Controller
{
    private const WRITE_ROLES = ['admin', 'commercial', 'responsable_commercial', 'chef_projet', 'logisticien', 'responsable_achats'];

    private function ensureWriteAccess(Request $request): void
    {
        if (! $request->user()?->hasRole(...self::WRITE_ROLES)) {
            abort(403, 'Accès refusé : rôle non autorisé à modifier les référentiels M0.');
        }
    }

    // --- CLIENTS ---
    public function clientsIndex(Request $request): JsonResponse
    {
        $query = RefClient::query();
        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('nom', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }
        if ($request->filled('actif')) {
            $query->where('actif', filter_var($request->input('actif'), FILTER_VALIDATE_BOOLEAN));
        }

        return response()->json(['data' => $query->orderByDesc('actif')->orderBy('nom')->get()]);
    }

    public function clientsStore(Request $request): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:ref_clients,code'],
            'nom' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(['entreprise', 'particulier', 'institution'])],
            'contact' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:ref_clients,email'],
            'telephone' => ['nullable', 'string', 'max:40'],
            'adresse' => ['nullable', 'string'],
        ]);

        return response()->json(['data' => RefClient::create($data)], 201);
    }

    public function clientsUpdate(Request $request, RefClient $client): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $data = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:40', Rule::unique('ref_clients', 'code')->ignore($client->id)],
            'nom' => ['sometimes', 'required', 'string', 'max:255'],
            'type' => ['sometimes', 'required', Rule::in(['entreprise', 'particulier', 'institution'])],
            'contact' => ['nullable', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('ref_clients', 'email')->ignore($client->id)],
            'telephone' => ['nullable', 'string', 'max:40'],
            'adresse' => ['nullable', 'string'],
            'actif' => ['sometimes', 'boolean'],
        ]);

        $client->update($data);

        return response()->json(['data' => $client]);
    }

    public function clientsToggle(Request $request, RefClient $client): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $client->update(['actif' => ! $client->actif]);

        return response()->json(['data' => $client]);
    }

    // --- PRESTATIONS & MATERIEL ---
    public function prestationsIndex(Request $request): JsonResponse
    {
        $query = RefPrestation::query();
        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('designation', 'like', "%{$search}%")
                    ->orWhere('reference', 'like', "%{$search}%")
                    ->orWhere('categorie', 'like', "%{$search}%");
            });
        }
        if ($type = $request->input('type')) {
            $query->where('type', $type);
        }
        if ($request->filled('actif')) {
            $query->where('actif', filter_var($request->input('actif'), FILTER_VALIDATE_BOOLEAN));
        }

        return response()->json(['data' => $query->orderByDesc('actif')->orderBy('designation')->get()]);
    }

    public function prestationsStore(Request $request): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:50', 'unique:ref_prestations,reference'],
            'categorie' => ['required', 'string', 'max:100'],
            'designation' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'unite' => ['required', 'string', 'max:40'],
            'type' => ['required', Rule::in(['service', 'materiel'])],
            'quantite_parc' => ['required_if:type,materiel', 'integer', 'min:0'],
            'etat_materiel' => ['nullable', 'string', 'max:40'],
            'prix_vente' => ['required', 'numeric', 'min:0'],
            'cout_estime' => ['required', 'numeric', 'min:0'],
        ]);

        return response()->json(['data' => RefPrestation::create($data)], 201);
    }

    public function prestationsUpdate(Request $request, RefPrestation $prestation): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $data = $request->validate([
            'reference' => ['sometimes', 'required', 'string', 'max:50', Rule::unique('ref_prestations', 'reference')->ignore($prestation->id)],
            'categorie' => ['sometimes', 'required', 'string', 'max:100'],
            'designation' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'unite' => ['sometimes', 'required', 'string', 'max:40'],
            'type' => ['sometimes', 'required', Rule::in(['service', 'materiel'])],
            'quantite_parc' => ['sometimes', 'integer', 'min:0'],
            'etat_materiel' => ['nullable', 'string', 'max:40'],
            'prix_vente' => ['sometimes', 'required', 'numeric', 'min:0'],
            'cout_estime' => ['sometimes', 'required', 'numeric', 'min:0'],
            'actif' => ['sometimes', 'boolean'],
        ]);

        $prestation->update($data);

        return response()->json(['data' => $prestation]);
    }

    public function prestationsToggle(Request $request, RefPrestation $prestation): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $prestation->update(['actif' => ! $prestation->actif]);

        return response()->json(['data' => $prestation]);
    }

    // --- PACKAGES ---
    public function packagesIndex(Request $request): JsonResponse
    {
        $query = RefPackage::query()->with('prestations');
        if ($request->filled('actif')) {
            $query->where('actif', filter_var($request->input('actif'), FILTER_VALIDATE_BOOLEAN));
        }

        return response()->json(['data' => $query->orderByDesc('actif')->orderBy('nom')->get()]);
    }

    public function packagesStore(Request $request): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:ref_packages,code'],
            'nom' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'prix_package' => ['required', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.prestation_id' => ['required', 'exists:ref_prestations,id'],
            'items.*.quantite' => ['required', 'integer', 'min:1'],
        ]);

        $activeCount = RefPrestation::query()
            ->whereIn('id', collect($data['items'])->pluck('prestation_id'))
            ->where('actif', true)
            ->count();

        if ($activeCount < 1) {
            return response()->json(['message' => 'RG5 : Un package doit contenir au moins une prestation active.'], 422);
        }

        $package = DB::transaction(function () use ($data) {
            $package = RefPackage::create([
                'code' => $data['code'],
                'nom' => $data['nom'],
                'description' => $data['description'] ?? null,
                'prix_package' => $data['prix_package'],
            ]);

            $sync = [];
            foreach ($data['items'] as $item) {
                $sync[$item['prestation_id']] = ['quantite' => $item['quantite']];
            }
            $package->prestations()->sync($sync);

            return $package->load('prestations');
        });

        return response()->json(['data' => $package], 201);
    }

    public function packagesToggle(Request $request, RefPackage $package): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $package->update(['actif' => ! $package->actif]);

        return response()->json(['data' => $package->load('prestations')]);
    }

    // --- LIEUX & SALLES ---
    public function lieuxIndex(Request $request): JsonResponse
    {
        $query = RefLieu::query()->with('salles');
        if ($request->filled('actif')) {
            $query->where('actif', filter_var($request->input('actif'), FILTER_VALIDATE_BOOLEAN));
        }

        return response()->json(['data' => $query->orderByDesc('actif')->orderBy('nom')->get()]);
    }

    public function lieuxStore(Request $request): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:ref_lieux,code'],
            'nom' => ['required', 'string', 'max:255'],
            'adresse' => ['required', 'string', 'max:255'],
            'ville' => ['required', 'string', 'max:100'],
            'capacite' => ['required', 'integer', 'min:0'],
            'contact' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        return response()->json(['data' => RefLieu::create($data)->load('salles')], 201);
    }

    public function lieuxToggle(Request $request, RefLieu $lieu): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $lieu->update(['actif' => ! $lieu->actif]);

        return response()->json(['data' => $lieu->load('salles')]);
    }

    public function sallesStore(Request $request, RefLieu $lieu): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'decoupable' => ['boolean'],
            'capacite_theatre' => ['required', 'integer', 'min:0'],
            'capacite_classe' => ['required', 'integer', 'min:0'],
            'capacite_cocktail' => ['required', 'integer', 'min:0'],
            'capacite_banquet' => ['required', 'integer', 'min:0'],
            'capacite_atelier' => ['required', 'integer', 'min:0'],
        ]);

        $salle = $lieu->salles()->create($data);

        return response()->json(['data' => $salle], 201);
    }

    public function sallesToggle(Request $request, RefSalle $salle): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $salle->update(['actif' => ! $salle->actif]);

        return response()->json(['data' => $salle]);
    }

    // --- FOURNISSEURS ---
    public function fournisseursIndex(Request $request): JsonResponse
    {
        $query = RefFournisseur::query();
        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('nom', 'like', "%{$search}%")
                    ->orWhere('categorie_service', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }
        if ($request->filled('actif')) {
            $query->where('actif', filter_var($request->input('actif'), FILTER_VALIDATE_BOOLEAN));
        }

        return response()->json(['data' => $query->orderByDesc('actif')->orderBy('nom')->get()]);
    }

    public function fournisseursStore(Request $request): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:ref_fournisseurs,code'],
            'nom' => ['required', 'string', 'max:255'],
            'categorie_service' => ['required', 'string', 'max:100'],
            'contact' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:ref_fournisseurs,email'],
            'telephone' => ['nullable', 'string', 'max:40'],
            'conditions_paiement' => ['nullable', 'string', 'max:150'],
        ]);

        return response()->json(['data' => RefFournisseur::create($data)], 201);
    }

    public function fournisseursToggle(Request $request, RefFournisseur $fournisseur): JsonResponse
    {
        $this->ensureWriteAccess($request);
        $fournisseur->update(['actif' => ! $fournisseur->actif]);

        return response()->json(['data' => $fournisseur]);
    }
}
