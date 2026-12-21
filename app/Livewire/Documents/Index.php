<?php

namespace App\Livewire\Documents;

use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\Employee;
use App\Support\Audit;
use App\Support\Documents;
use App\Support\SimplePdf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Documents: one row per person (in scope), and the company templates. */
class Index extends Component
{
    use WithFileUploads;

    #[Url(except: 'people')]
    public string $tab = 'people';

    #[Url(as: 'dept', except: '')]
    public string $dept = '';

    #[Url(as: 'type', except: '')]
    public string $type = '';

    #[Url(as: 'expiry', except: '')]
    public string $expiry = '';

    // upload a document
    public bool $uOpen = false;

    public string $uEmp = '';

    public string $uType = 'Contract';

    public string $uTitle = '';

    public string $uExpires = '';

    public $uFile = null;

    /** Company policies shown on the Policies tab (demo list). */
    public const POLICIES = [['POL-001', 'Employee handbook', 'v3.2'], ['POL-002', 'Leave & attendance policy', 'v2.0'], ['POL-003', 'Code of conduct', 'v1.4'], ['POL-004', 'IT & data security policy', 'v2.1']];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    // template: new or new version
    public bool $tOpen = false;

    public ?int $tFor = null;           // null = a new template

    public string $tName = '';

    public string $tDescription = '';

    public string $tNote = '';

    public $tFile = null;

    private function me(): Employee
    {
        return Auth::user()->employee;
    }

    public function setTab(string $tab): void
    {
        $this->tab = match (true) {
            $tab === 'templates' && Documents::canDownloadTemplates($this->me()) => 'templates',
            $tab === 'policies' => 'policies',
            default => 'people',
        };
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'dept', 'type', 'expiry');
    }

    public function openUpload(?int $employeeId = null): void
    {
        abort_unless(Documents::canUpload($this->me()), 403);
        $this->reset('uTitle', 'uExpires', 'uFile');
        $this->uType = 'Contract';
        $this->uEmp = (string) ($employeeId ?? '');
        $this->resetValidation();
        $this->uOpen = true;
    }

    public function saveUpload(): void
    {
        abort_unless(Documents::canUpload($this->me()), 403);
        $this->resetValidation();
        $emp = Employee::active()->find((int) $this->uEmp);
        if (! $emp) {
            $this->addError('uEmp', 'Choose the employee.');

            return;
        }
        if ($this->uFile) {
            $this->validate(['uFile' => ['file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240']], ['uFile.mimes' => 'The file must be a PDF, Word, JPG or PNG file.', 'uFile.max' => 'The file must be 10 MB or smaller.'], ['uFile' => 'file']);
        }
        try {
            Documents::upload($this->me(), $emp, ['type' => $this->uType, 'title' => $this->uTitle, 'expires_on' => $this->uExpires], $this->uFile);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $msgs) {
                $this->addError(['type' => 'uType', 'title' => 'uTitle', 'expires_on' => 'uExpires', 'file' => 'uFile'][$field] ?? 'uFile', $msgs[0]);
            }

            return;
        }
        $this->uOpen = false;
        $this->dispatch('toast', message: 'Document uploaded');
    }

    public function policy(string $id)
    {
        $p = collect(self::POLICIES)->firstWhere(0, $id);
        abort_unless($p, 404);
        $pdf = new SimplePdf;
        $pdf->text(56, 70, \App\Support\Company::name(), 15, true)->text(56, 86, 'Private & Confidential', 9, false, 'left', [107, 122, 153])->line(56, 96, 539, 96, 1.6, [27, 37, 64]);
        $pdf->text(56, 140, strtoupper($p[1]), 13, true)->text(56, 164, 'Version '.$p[2].' - placeholder for the demo. Upload your own file to replace it.', 10, false, 'left', [68, 80, 107]);
        Audit::record('Policy Downloaded', $p[1], $p[0].' '.$p[2]);
        $this->dispatch('toast', message: 'Downloaded '.$p[1]);

        return response()->streamDownload(fn () => print ($pdf->output()), Str::slug($p[1]).'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function openTemplate(?int $id = null): void
    {
        abort_unless($this->me()->isHr(), 403);
        $this->tFor = $id;
        $this->reset('tName', 'tDescription', 'tNote', 'tFile');
        $this->tDescription = $id ? (string) DocumentTemplate::findOrFail($id)->description : '';
        $this->resetValidation();
        $this->tOpen = true;
    }

    public function saveTemplate(): void
    {
        abort_unless($this->me()->isHr(), 403);
        $this->resetValidation();
        if ($this->tFile) {
            $this->validate(['tFile' => ['file', 'mimes:pdf,doc,docx', 'max:10240']], ['tFile.mimes' => 'The template must be a PDF or Word file.', 'tFile.max' => 'The template must be 10 MB or smaller.'], ['tFile' => 'file']);
        }
        try {
            Documents::addTemplateVersion($this->me(), $this->tFor ? DocumentTemplate::findOrFail($this->tFor) : null, $this->tName, $this->tDescription, $this->tNote, $this->tFile);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $msgs) {
                $this->addError(['file' => 'tFile', 'name' => 'tName'][$field] ?? 'tFile', $msgs[0]);
            }

            return;
        }
        $this->tOpen = false;
        $this->dispatch('toast', message: $this->tFor ? 'New version saved' : 'Template added');
    }

    public function closeModal(): void
    {
        $this->tOpen = $this->uOpen = false;
        $this->resetValidation();
    }

    public function render()
    {
        $me = $this->me();
        $q = mb_strtolower(trim($this->search));
        $people = Employee::visibleTo($me)->active()->with('department')->orderBy('code')->get()
            ->filter(fn (Employee $e) => Documents::canView($me, $e))
            ->filter(fn (Employee $e) => $this->dept === '' || (string) $e->department_id === $this->dept);
        $docs = Document::whereIn('employee_id', $people->pluck('id'))->orderByDesc('id')->get()->groupBy('employee_id');
        $match = function (Document $d) {
            return ($this->type === '' || $d->type === $this->type)
                && ($this->expiry === '' || match ($this->expiry) {
                    'soon' => $d->expiry() === 'soon', 'expired' => $d->expiry() === 'expired', 'none' => ! $d->expires_on, default => true,
                });
        };
        $rows = $people->map(function (Employee $e) use ($docs, $match, $q) {
            $all = $docs->get($e->id, collect());
            $hit = $all->filter(fn ($d) => $match($d) && ($q === '' || str_contains(mb_strtolower($e->name.' '.$e->code.' '.$d->type.' '.$d->file_name.' '.$e->department->name), $q)));

            return $hit->isEmpty() ? null : ['e' => $e, 'count' => $all->count(), 'types' => $all->pluck('type')->unique()->values(), 'last' => $all->first()?->created_at,
                'expired' => $all->filter(fn ($x) => $x->expiry() === 'expired')->count(), 'soon' => $all->filter(fn ($x) => $x->expiry() === 'soon')->count()];
        })->filter()->values();

        return view('livewire.documents.index', [
            'me' => $me, 'rows' => $rows, 'canTemplates' => Documents::canDownloadTemplates($me), 'isHr' => $me->isHr(), 'seesAll' => $me->seesAll(),
            'departments' => Department::orderBy('name')->get(), 'allTypes' => Document::TYPES, 'policies' => self::POLICIES,
            'filtered' => $this->search !== '' || $this->dept !== '' || $this->type !== '' || $this->expiry !== '',
            'people' => $this->uOpen ? Employee::visibleTo($me)->active()->orderBy('code')->get() : collect(),
            'templates' => $this->tab === 'templates' ? DocumentTemplate::with('versions.uploader')->orderBy('id')->get() : collect(),
            'versionFor' => $this->tFor ? DocumentTemplate::find($this->tFor) : null,
        ]);
    }
}
