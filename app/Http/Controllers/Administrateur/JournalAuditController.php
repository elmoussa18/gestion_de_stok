<?php

namespace App\Http\Controllers\Administrateur;

use App\Http\Controllers\Controller;
use App\Models\JournalAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JournalAuditController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = JournalAudit::query()->with('acteur')->orderByDesc('id');

        if ($id = $request->query('boutique_id')) {
            $q->where('boutique_id', $id);
        }
        if ($action = $request->query('action')) {
            $q->where('action', 'like', $action . '%'); // ex : action=boutique.
        }
        if ($acteur = $request->query('acteur')) {
            $q->where('acteur_type', $acteur); // administrateur | boutiquier
        }
        if ($du = $request->query('du')) {
            $q->whereDate('created_at', '>=', $du);
        }
        if ($au = $request->query('au')) {
            $q->whereDate('created_at', '<=', $au);
        }

        return response()->json($q->paginate(50));
    }
}
