<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Conversion;
use App\Models\ReferenceConfig;
use App\Models\CommandEntry;
use App\Models\RagDocument;
use App\Models\RagQuery;
use App\Models\ConversionRule;
use App\Models\ConversionRestriction;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        // ── Conversiones ──────────────────────────────────────────────────────
        $totalConversions  = Conversion::count();
        $approvedRag       = Conversion::where('validated', true)->count();
        $pendingApproval   = Conversion::where('validated', false)->count();
        $thisWeek          = Conversion::where('created_at', '>=', now()->subDays(7))->count();
        $thisMonth         = Conversion::where('created_at', '>=', now()->subDays(30))->count();

        $byVendor = Conversion::select('vendor', DB::raw('count(*) as total'))
            ->groupBy('vendor')
            ->orderByDesc('total')
            ->get()
            ->keyBy('vendor');

        $byRole = Conversion::select('role', DB::raw('count(*) as total'))
            ->groupBy('role')
            ->orderByDesc('total')
            ->get();

        // Tendencia últimos 7 días (conversiones por día)
        $dailyTrend = Conversion::select(
                DB::raw('DATE(created_at) as day'),
                DB::raw('count(*) as total')
            )
            ->where('created_at', '>=', now()->subDays(6))
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day');

        // ── Biblioteca de Referencias RAG ─────────────────────────────────────
        $totalRefs  = ReferenceConfig::count();
        $activeRefs = ReferenceConfig::where('active', true)->count();

        $refsByVendor = ReferenceConfig::select('vendor', DB::raw('count(*) as total'))
            ->where('active', true)
            ->groupBy('vendor')
            ->orderByDesc('total')
            ->get();

        // ── RAG Engine ───────────────────────────────────────────────────────
        $ragDocs    = RagDocument::count();
        $ragQueries = RagQuery::count();

        // ── Diccionario de Comandos ───────────────────────────────────────────
        $totalCommands  = CommandEntry::count();
        $activeCommands = CommandEntry::where('active', true)->count();

        $commandsByVendor = CommandEntry::select('vendor_target as vendor', DB::raw('count(*) as total'))
            ->where('active', true)
            ->groupBy('vendor_target')
            ->orderByDesc('total')
            ->get();

        // ── Reglas y Restricciones ────────────────────────────────────────────
        $conversionRules  = ConversionRule::count();
        $restrictions     = ConversionRestriction::count();

        // ── Conversiones recientes ────────────────────────────────────────────
        $recentConversions = Conversion::latest()->limit(8)->get();

        // ── Tasa de aprobación ────────────────────────────────────────────────
        $approvalRate = $totalConversions > 0
            ? round(($approvedRag / $totalConversions) * 100, 1)
            : 0;

        return view('admin.dashboard', compact(
            'totalConversions', 'approvedRag', 'pendingApproval',
            'thisWeek', 'thisMonth', 'byVendor', 'byRole', 'dailyTrend',
            'totalRefs', 'activeRefs', 'refsByVendor',
            'ragDocs', 'ragQueries',
            'totalCommands', 'activeCommands', 'commandsByVendor',
            'conversionRules', 'restrictions',
            'recentConversions', 'approvalRate'
        ));
    }
}
