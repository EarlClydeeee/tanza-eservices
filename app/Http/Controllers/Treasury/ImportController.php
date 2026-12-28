<?php

namespace App\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Services\BillImporter;
use Illuminate\Http\Request;

class ImportController extends Controller
{
    public function create()
    {
        return view('treasury.import', ['services' => Service::where('kind', 'pay')->orderBy('name')->get()]);
    }

    public function store(Request $request, BillImporter $importer)
    {
        $data = $request->validate(['service_id' => 'required|integer', 'file' => 'required|file|mimes:csv,txt|max:10240']);
        $service = Service::where('kind', 'pay')->findOrFail($data['service_id']);
        $result = $importer->import($service, $request->file('file')->getRealPath(), $request->user());

        return back()->with('result', $result);
    }
}
