<?php

namespace App\Livewire\Documents;

use App\Models\Document;
use App\Models\Employee;
use App\Support\Documents;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;

/** All of one person's documents in one view. HR adds; nobody replaces or deletes. */
class Person extends Component
{
    use WithFileUploads;

    public Employee $employee;

    public bool $open = false;

    public string $type = 'Contract';

    public string $title = '';

    public string $expires = '';

    public $file = null;

    public function mount(Employee $employee): void
    {
        abort_unless(Documents::canView(Auth::user()->employee, $employee), 403);
        $this->employee = $employee;
    }

    public function openUpload(): void
    {
        abort_unless(Documents::canUpload(Auth::user()->employee), 403);
        $this->reset('title', 'expires', 'file');
        $this->type = 'Contract';
        $this->resetValidation();
        $this->open = true;
    }

    public function save(): void
    {
        abort_unless(Documents::canUpload(Auth::user()->employee), 403);
        $this->resetValidation();
        if ($this->file) {
            $this->validate(['file' => ['file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240']], ['file.mimes' => 'The file must be a PDF, Word, JPG or PNG file.', 'file.max' => 'The file must be 10 MB or smaller.']);
        }
        try {
            Documents::upload(Auth::user()->employee, $this->employee, ['type' => $this->type, 'title' => $this->title, 'expires_on' => $this->expires], $this->file);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $msgs) {
                $this->addError(['type' => 'type', 'title' => 'title', 'expires_on' => 'expires', 'file' => 'file'][$field] ?? 'file', $msgs[0]);
            }

            return;
        }
        $this->open = false;
        $this->dispatch('toast', message: 'Document uploaded');
    }

    public function close(): void
    {
        $this->open = false;
        $this->resetValidation();
    }

    public function render()
    {
        return view('livewire.documents.person', ['docs' => Document::with('uploader')->where('employee_id', $this->employee->id)->orderByDesc('id')->get(), 'canUpload' => Documents::canUpload(Auth::user()->employee), 'types' => Document::TYPES]);
    }
}
