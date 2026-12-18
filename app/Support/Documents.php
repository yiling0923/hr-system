<?php

namespace App\Support;

use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\Employee;
use App\Models\TemplateVersion;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** People's documents and the company templates (docs/FLOW.md section 9b). Only HR adds; files are never replaced or deleted. */
class Documents
{
    private static function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    /** The person, their Head (department), HR, GM and CEO; the GM never sees the CEO's documents. */
    public static function canView(Employee $me, Employee $of): bool
    {
        if ($me->is($of)) {
            return true;
        }

        return $me->canView($of) && (! $of->isCeo() || $me->canSeeSensitive($of));
    }

    public static function canUpload(Employee $me): bool
    {
        return $me->isHr();
    }

    public static function canDownloadTemplates(Employee $me): bool
    {
        return $me->seesAll() || $me->isHead();
    }

    public static function upload(Employee $hr, Employee $of, array $in, ?UploadedFile $file): Document
    {
        if (! self::canUpload($hr)) {
            self::fail('file', 'Only HR can add documents.');
        }
        if (! in_array($in['type'] ?? '', Document::TYPES, true)) {
            self::fail('type', 'Choose the type of document.');
        }
        $title = trim((string) ($in['title'] ?? ''));
        $title = $title === '' ? (string) $in['type'] : $title;
        if (mb_strlen($title) > 120) {
            self::fail('title', 'Keep the title to 120 characters.');
        }
        $exp = trim((string) ($in['expires_on'] ?? ''));
        if ($exp !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $exp)) {
            self::fail('expires_on', 'Choose a valid date.');
        }
        if (! $file) {
            self::fail('file', 'Choose a file to add.');
        }
        $d = Document::create([
            'employee_id' => $of->id, 'type' => $in['type'], 'title' => $title, 'expires_on' => $exp ?: null, 'uploaded_by' => $hr->id,
            'path' => $file->storeAs('documents', bin2hex(random_bytes(12)).'.'.strtolower($file->getClientOriginalExtension() ?: 'pdf'), 'local'),
            'file_name' => $file->getClientOriginalName(), 'size' => (int) $file->getSize(),
        ]);
        Audit::record('Document Added', $of->code, "{$of->name}: {$d->type} — {$title}", $of, actor: $hr);

        return $d;
    }

    /** A new version of a template (the old ones stay). A new template is created when $slug is null. */
    public static function addTemplateVersion(Employee $hr, ?DocumentTemplate $template, string $name, ?string $description, ?string $note, UploadedFile|string|null $file, ?string $fileName = null): TemplateVersion
    {
        if (! $hr->isHr()) {
            self::fail('file', 'Only HR can add or replace a template.');
        }
        if (! $file) {
            self::fail('file', 'Choose a file.');
        }
        $name = trim($name);
        if (! $template) {
            if ($name === '' || mb_strlen($name) > 80) {
                self::fail('name', 'Give the template a name (up to 80 characters).');
            }
            $template = DocumentTemplate::create(['slug' => \Illuminate\Support\Str::slug($name).'-'.substr(bin2hex(random_bytes(2)), 0, 4), 'name' => $name, 'description' => trim((string) $description) ?: null]);
        }
        elseif (trim((string) $description) !== '' && trim((string) $description) !== $template->description) {
            $template->update(['description' => trim((string) $description)]);
        }
        $version = (int) $template->versions()->max('version') + 1;
        $isUpload = $file instanceof UploadedFile;
        $path = 'templates/'.bin2hex(random_bytes(10)).'.'.($isUpload ? strtolower($file->getClientOriginalExtension() ?: 'pdf') : 'pdf');
        $isUpload ? $file->storeAs(dirname($path), basename($path), 'local') : \Illuminate\Support\Facades\Storage::disk('local')->put($path, $file);
        $v = $template->versions()->create(['version' => $version, 'path' => $path, 'file_name' => $isUpload ? $file->getClientOriginalName() : ($fileName ?? $template->slug.'.pdf'), 'note' => trim((string) $note) ?: null, 'uploaded_by' => $hr->id]);
        Audit::record($version === 1 ? 'Template Added' : 'Template Replaced', $template->name, "Version {$version}".($v->note ? ' — '.$v->note : ''), null, actor: $hr);

        return $v;
    }
}
