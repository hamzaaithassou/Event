<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ErpParametre;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function parametresIndex(): JsonResponse
    {
        return response()->json(['data' => ErpParametre::query()->orderBy('cle')->get()]);
    }

    public function parametresUpdate(Request $request): JsonResponse
    {
        if (! $request->user()?->hasRole('admin', 'responsable_commercial', 'direction')) {
            abort(403, 'Accès refusé.');
        }

        $data = $request->validate([
            'parametres' => ['required', 'array', 'min:1'],
            'parametres.*.cle' => ['required', 'string', 'max:80'],
            'parametres.*.valeur' => ['required', 'string', 'max:255'],
        ]);

        foreach ($data['parametres'] as $param) {
            ErpParametre::query()->updateOrCreate(
                ['cle' => $param['cle']],
                ['valeur' => $param['valeur']],
            );
        }

        return response()->json(['data' => ErpParametre::query()->orderBy('cle')->get()]);
    }

    public function usersIndex(Request $request): JsonResponse
    {
        if (! $request->user()?->hasRole('admin')) {
            abort(403, 'Accès réservé à l’administrateur.');
        }

        return response()->json([
            'data' => User::query()->select(['id', 'name', 'email', 'role', 'actif', 'created_at'])->orderBy('name')->get(),
        ]);
    }

    public function userUpdateRole(Request $request, User $user): JsonResponse
    {
        if (! $request->user()?->hasRole('admin')) {
            abort(403, 'Accès réservé à l’administrateur.');
        }

        $data = $request->validate([
            'role' => ['required', Rule::in([
                'admin',
                'commercial',
                'responsable_commercial',
                'chef_projet',
                'logisticien',
                'responsable_achats',
                'direction',
            ])],
            'actif' => ['sometimes', 'boolean'],
        ]);

        $user->update($data);

        return response()->json(['data' => $user->only(['id', 'name', 'email', 'role', 'actif'])]);
    }
}
