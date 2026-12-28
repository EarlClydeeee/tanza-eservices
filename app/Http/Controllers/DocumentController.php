<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\ServiceRequest;
use App\Services\DocumentStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class DocumentController extends Controller
{
    /** Checks access, then sends the person to a link that expires in 5 minutes. */
    public function open(Request $request, Document $document)
    {
        $this->allow($request, $document);
        if (! $request->user()->isResident()) {
            AuditLog::record('document.viewed', $document->request->reference, ['document' => $document->id, 'type' => $document->type]);
        }

        return redirect()->to(URL::temporarySignedRoute('document.file', now()->addMinutes(5), $document));
    }

    public function file(Request $request, Document $document, DocumentStore $store)
    {
        $this->allow($request, $document);
        $name = addcslashes(preg_replace('/[^\x20-\x7E]/', '_', $document->original_name), '"\\');

        return response($store->read($document), 200, [
            'Content-Type' => $document->mime,
            'Content-Disposition' => 'inline; filename="'.$name.'"',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src 'self'; object-src 'self'; plugin-types application/pdf",
        ]);
    }

    private function allow(Request $request, Document $document): void
    {
        $user = $request->user();
        abort_unless($user->isResident() || $request->session()->get('two_factor_user') === $user->id, 404);
        abort_unless(! $document->purged_at && ServiceRequest::visibleTo($user)->whereKey($document->request_id)->exists(), 404);
    }
}
