<?php

namespace App\Http\Controllers;

use App\Models\CommandEntry;
use Illuminate\Http\Request;

class CommandEntryController extends Controller
{
    public function index(Request $request)
    {
        $vendor = $request->input('vendor', 'exos');

        $entries = CommandEntry::where('vendor_target', $vendor)
            ->orderBy('category')
            ->orderBy('id')
            ->get();

        $groupedByCategory = $entries->groupBy('category');
        $vendors = CommandEntry::vendorTargets();
        $totalActive = CommandEntry::where('vendor_target', $vendor)->where('active', true)->count();

        return view('command-dictionary.index', compact(
            'groupedByCategory', 'vendors', 'vendor', 'totalActive'
        ));
    }

    public function create(Request $request)
    {
        $vendors = CommandEntry::vendorTargets();
        $defaultVendor = $request->input('vendor', 'exos');
        return view('command-dictionary.create', compact('vendors', 'defaultVendor'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'vendor_target' => 'required|in:' . implode(',', array_keys(CommandEntry::vendorTargets())),
            'category'      => 'required|string|max:50',
            'intent'        => 'required|string|max:150',
            'command'       => 'required|string',
            'notes'         => 'nullable|string|max:2000',
            'active'        => 'nullable|boolean',
        ]);

        $data['category'] = strtolower(trim($data['category']));
        $data['active']   = $request->boolean('active', true);

        CommandEntry::create($data);

        return redirect()->route('admin.command-dictionary.index', ['vendor' => $data['vendor_target']])
            ->with('success', 'Comando agregado correctamente.');
    }

    public function edit(CommandEntry $commandEntry)
    {
        $vendors = CommandEntry::vendorTargets();
        return view('command-dictionary.edit', compact('commandEntry', 'vendors'));
    }

    public function update(Request $request, CommandEntry $commandEntry)
    {
        $data = $request->validate([
            'vendor_target' => 'required|in:' . implode(',', array_keys(CommandEntry::vendorTargets())),
            'category'      => 'required|string|max:50',
            'intent'        => 'required|string|max:150',
            'command'       => 'required|string',
            'notes'         => 'nullable|string|max:2000',
            'active'        => 'nullable|boolean',
        ]);

        $data['category'] = strtolower(trim($data['category']));
        $data['active']   = $request->boolean('active', true);

        $commandEntry->update($data);

        return redirect()->route('admin.command-dictionary.index', ['vendor' => $data['vendor_target']])
            ->with('success', 'Comando actualizado correctamente.');
    }

    public function destroy(CommandEntry $commandEntry)
    {
        $vendor = $commandEntry->vendor_target;
        $commandEntry->delete();
        return redirect()->route('admin.command-dictionary.index', ['vendor' => $vendor])
            ->with('success', 'Comando eliminado.');
    }

    public function toggleActive(CommandEntry $commandEntry)
    {
        $commandEntry->update(['active' => !$commandEntry->active]);
        $state = $commandEntry->active ? 'activado' : 'desactivado';
        return back()->with('success', "Comando {$state}.");
    }
}
