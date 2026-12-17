<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\TemplateVersion;
use App\Support\Audit;
use App\Support\Documents;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class DocumentFileController extends Controller
{
    public function document(Document $document)
    {
        $me = Auth::user()->employee;
        abort_unless(Documents::canView($me, $document->employee), 403);
        abort_unless(Storage::disk('local')->exists($document->path), 404);
        Audit::record('Document Downloaded', $document->employee->code, $document->employee->name.': '.$document->title, $document->employee);

        return Storage::disk('local')->download($document->path, $document->file_name);
    }

    /** The newest version, or a given one. */
    public function template(DocumentTemplate $template, ?int $version = null)
    {
        abort_unless(Documents::canDownloadTemplates(Auth::user()->employee), 403);
        $v = $version ? $template->versions()->where('version', $version)->firstOrFail() : $template->latest();
        abort_unless($v && Storage::disk('local')->exists($v->path), 404);
        Audit::record('Template Downloaded', $template->name, 'Version '.$v->version);

        return Storage::disk('local')->download($v->path, $v->file_name);
    }
}
