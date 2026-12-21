<?php

namespace App\Http\Controllers;

use App\Models\Sapeur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AdminSapeurController extends Controller
{
    /**
     * Suppression d'un lien sapeur/utilisateur
     */
    public function destroy(Request $request, int $sapeurId): JsonResponse
    {
        $link = Sapeur::find($sapeurId);
        Sapeur::where('id', '=', $sapeurId)->delete();

        Log::info('Lien sapeur supprimé (admin)', [
            'actor_id' => Auth::id(),
            'user_id' => $link?->user_id,
            'organisation_id' => $link?->organisation_id,
            'sapeur_id' => $link?->sapeur_id,
            'ip' => $request->ip(),
        ]);

        return response()->json(null, 204);
    }
}
