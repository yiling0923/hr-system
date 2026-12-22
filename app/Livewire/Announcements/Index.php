<?php

namespace App\Livewire\Announcements;

use App\Models\Announcement;
use App\Models\Department;
use App\Models\Employee;
use App\Support\Announcements;
use App\Support\Audit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Announcements')]
class Index extends Component
{
    use WithFileUploads;

    public $file = null;

    public bool $dropFile = false;

    public bool $formOpen = false;

    public ?int $editId = null;

    public string $title = '';

    public string $body = '';

    public string $dept = '';

    public string $until = '';

    public bool $important = false;

    private function me(): Employee
    {
        return Auth::user()->employee;
    }

    private function mayPost(): bool
    {
        return Announcements::canPost($this->me());
    }

    public function openNew(): void
    {
        abort_unless($this->mayPost(), 403);
        $this->reset('editId', 'title', 'body', 'dept', 'until', 'important', 'file', 'dropFile');
        $this->resetValidation();
        $this->formOpen = true;
    }

    public function openEdit(int $id): void
    {
        abort_unless($this->mayPost(), 403);
        $a = Announcement::live()->findOrFail($id);
        $this->editId = $a->id;
        $this->title = $a->title;
        $this->body = $a->body;
        $this->dept = (string) ($a->department_id ?? '');
        $this->until = $a->show_until?->format('Y-m-d') ?? '';
        $this->important = $a->important;
        $this->reset('file', 'dropFile');
        $this->resetValidation();
        $this->formOpen = true;
    }

    public function save(): void
    {
        abort_unless($this->mayPost(), 403);
        $this->validate([
            'title' => ['required', 'string', 'min:3', 'max:120'],
            'body' => ['required', 'string', 'min:3', 'max:600'],
            'dept' => ['nullable', 'exists:departments,id'],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], ['title.required' => 'Give the notice a short title.', 'body.required' => 'Write the message.', 'until.after_or_equal' => 'The end date cannot be in the past.', 'file.mimes' => 'The file must be a PDF, JPG or PNG.', 'file.max' => 'The file must be 10 MB or smaller.'], ['until' => 'end date']);
        $data = ['title' => trim($this->title), 'body' => trim($this->body), 'department_id' => $this->dept !== '' ? (int) $this->dept : null, 'show_until' => $this->until ?: null, 'important' => $this->important];
        $store = fn () => $this->file ? ['file_path' => $this->file->store('announcements', 'local'), 'file_name' => $this->file->getClientOriginalName()] : [];
        if ($this->editId) {
            $a = Announcement::live()->findOrFail($this->editId);
            if ($this->file || $this->dropFile) {
                $a->file_path && Storage::disk('local')->delete($a->file_path);
                $data += $this->file ? $store() : ['file_path' => null, 'file_name' => null];
            }
            $a->update($data);
            Audit::record('Announcement Edited', $a->title);
        } else {
            $a = Announcement::create($data + $store() + ['created_by' => $this->me()->id]);
            Audit::record('Announcement Posted', $a->title, ($a->department_id ? $a->department->name : 'Everyone').($a->important ? ', important' : ''));
        }
        $this->formOpen = false;
        $this->dispatch('toast', message: $this->editId ? 'Notice updated' : 'Notice posted');
    }

    public function remove(int $id): void
    {
        abort_unless($this->mayPost(), 403);
        $a = Announcement::live()->findOrFail($id);
        $a->update(['removed_at' => now()]);
        Audit::record('Announcement Removed', $a->title);
        $this->dispatch('toast', message: 'Notice removed');
    }

    public function render()
    {
        $me = $this->me();
        $manage = $this->mayPost();
        $list = $manage
            ? Announcement::live()->with(['author', 'department'])->orderByDesc('important')->orderByDesc('id')->get()
            : Announcements::current($me);
        return view('livewire.announcements.index', [
            'me' => $me, 'manage' => $manage, 'list' => $list,
            'departments' => $manage ? Department::where('code', '!=', 'EXEC')->orderBy('name')->get() : collect(),
        ]);
    }
}
