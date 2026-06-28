<?php

namespace App\Http\Controllers;

use App\Models\ReferenceConfig;
use Illuminate\Http\Request;

class ReferenceConfigController extends Controller
{
    public function index()
    {
        $references = ReferenceConfig::orderBy('vendor')->orderBy('role')->orderBy('name')->get();
        return view('reference.index', compact('references'));
    }

    public function create()
    {
        return view('reference.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'name'           => 'required|string|max:100',
            'vendor'         => 'required|in:cisco,cisco-nxos,huawei,extreme,hp',
            'role'           => 'required|in:access,core,distribution,stack,collapsed-core',
            'equipment_type' => 'nullable|in:standalone,stack,distribution,core,border',
            'tags'           => 'nullable|array',
            'tags.*'         => 'string',
            'source_config'  => 'required|string|min:10',
            'target_config'  => 'required|string|min:10',
            'notes'          => 'nullable|string|max:2000',
        ]);

        ReferenceConfig::create(array_merge(
            $request->only(['name', 'vendor', 'role', 'source_config', 'target_config', 'notes']),
            [
                'equipment_type' => $request->input('equipment_type', 'standalone'),
                'tags'           => array_values(array_filter((array) $request->input('tags', []))),
            ]
        ));

        return redirect()->route('admin.reference.index')
            ->with('success', 'Configuración de referencia guardada correctamente.');
    }

    public function show(ReferenceConfig $reference)
    {
        return view('reference.show', compact('reference'));
    }

    public function edit(ReferenceConfig $reference)
    {
        return view('reference.edit', compact('reference'));
    }

    public function update(Request $request, ReferenceConfig $reference)
    {
        $request->validate([
            'name'           => 'required|string|max:100',
            'vendor'         => 'required|in:cisco,cisco-nxos,huawei,extreme,hp',
            'role'           => 'required|in:access,core,distribution,stack,collapsed-core',
            'equipment_type' => 'nullable|in:standalone,stack,distribution,core,border',
            'tags'           => 'nullable|array',
            'tags.*'         => 'string',
            'source_config'  => 'required|string|min:10',
            'target_config'  => 'required|string|min:10',
            'notes'          => 'nullable|string|max:2000',
        ]);

        $reference->update(array_merge(
            $request->only(['name', 'vendor', 'role', 'source_config', 'target_config', 'notes']),
            [
                'equipment_type' => $request->input('equipment_type', 'standalone'),
                'tags'           => array_values(array_filter((array) $request->input('tags', []))),
            ]
        ));

        return redirect()->route('admin.reference.show', $reference)
            ->with('success', 'Referencia actualizada correctamente.');
    }

    public function destroy(ReferenceConfig $reference)
    {
        $reference->delete();
        return redirect()->route('admin.reference.index')
            ->with('success', 'Referencia eliminada.');
    }

    /**
     * Activa / desactiva una referencia para el contexto RAG.
     */
    public function toggleActive(ReferenceConfig $reference)
    {
        $reference->update(['active' => !$reference->active]);
        $state = $reference->active ? 'activada' : 'desactivada';
        return back()->with('success', "Referencia {$state} para el contexto RAG.");
    }
}
