<?php

namespace App\Http\Controllers;

use App\Models\DocumentType;
use Illuminate\Http\Request;

class DocumentTypeController extends Controller
{

    public function index()
    {

        $documentTypes = DocumentType::all();
        return view('admin.documents.index', compact('documentTypes'));
    }

    public function create()
    {
        return view('admin.documents.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'main_type'   => 'required|string|max:255',
            'value'       => 'required|string|unique:document_types,value,' . $id,
            'title'       => 'required|string|max:255',
            'description' => 'required|string',
            'image_path'  => 'required|string|max:255',
            'price'       => 'required|numeric',
            'country'     => 'nullable|in:usa,eu,italy_greece,uk,albania',
            'currency'    => 'required|in:008,978',
            'estimate'    => 'nullable|integer|min:1',
        ]);


        DocumentType::create($validated);

        return redirect()->route('documents.index')->with('success', 'Document Type created successfully!');
    }

    public function show(string $id)
    {
        //
    }

    public function edit($id)
    {
        $documentType = DocumentType::findOrFail($id);
        return view('admin.documents.edit', compact('documentType'));
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'main_type'   => 'required|string|max:255',
            'value'       => 'required|string|unique:document_types,value,' . $id,
            'title'       => 'required|string|max:255',
            'description' => 'required|string',
            'image_path'  => 'required|string|max:255',
            'price'       => 'required|numeric',
            'country'     => 'nullable|in:usa,eu,italy_greece,uk,albania',
            'currency'    => 'required|in:008,978',
            'estimate'    => 'nullable|integer|min:1',
        ]);


        $documentType = DocumentType::findOrFail($id);
        $documentType->update($validated);

        return redirect()->route('documents.index')->with('success', 'Document Type updated successfully!');
    }

    public function destroy($id)
    {
        $documentType = DocumentType::findOrFail($id);
        $documentType->delete();

        return redirect()->route('documents.index')->with('success', 'Document Type deleted successfully!');
    }

    public function toggle($id)
    {
        $documentType = DocumentType::findOrFail($id);
        $documentType->update([
            'enabled' => !$documentType->enabled,
        ]);

        return redirect()->back()->with('success', 'Document type updated successfully.');
    }

}
