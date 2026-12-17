<?php

namespace App\Livewire\Documents;

use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\Employee;
use App\Support\Documents;
use Illuminate\Support\Facades\Auth;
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
        $this->tab = $tab === 'templates' && Documents::canDownloadTemplates($this->me()) ? 'templates' : 'people';
    }

    public function openTemplate(?int $id = null): void
    {
        abort_unless($this->me()->isHr(), 403);
        $this->tFor = $id;
        $this->reset('tName', 'tDescription', 'tNote', 'tFile');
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
        $this->tOpen = false;
        $this->resetValidation();
    }

    public function render()
    {
        $me = $this->me();
        $q = mb_strtolower(trim($this->search));
        $people = Employee::visibleTo($me)->active()->with('department')->orderBy('code')->get()
            ->filter(fn (Employee $e) => Documents::canView($me, $e))
            ->filter(fn ($e) => $q === '' || str_contains(mb_strtolower($e->name.' '.$e->code), $q));
        $docs = Document::whereIn('employee_id', $people->pluck('id'))->orderByDesc('id')->get()->groupBy('employee_id');
        $rows = $people->map(function (Employee $e) use ($docs) {
            $d = $docs->get($e->id, collect());

            return ['e' => $e, 'count' => $d->count(), 'types' => $d->pluck('type')->unique()->values(), 'last' => $d->first()?->created_at, 'warn' => $d->contains(fn ($x) => $x->expiry() === 'expired') ? 'expired' : ($d->contains(fn ($x) => $x->expiry() === 'soon') ? 'soon' : null)];
        })->values();

        return view('livewire.documents.index', [
            'me' => $me, 'rows' => $rows, 'canTemplates' => Documents::canDownloadTemplates($me), 'isHr' => $me->isHr(),
            'templates' => $this->tab === 'templates' ? DocumentTemplate::with('versions.uploader')->orderBy('name')->get() : collect(),
            'versionFor' => $this->tFor ? DocumentTemplate::find($this->tFor) : null,
        ]);
    }
}
