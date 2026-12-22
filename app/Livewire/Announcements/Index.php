<?php

namespace App\Livewire\Announcements;

use App\Models\Announcement;
use App\Models\Department;
use App\Models\Employee;
use App\Support\Announcements;
use App\Support\Audit;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Announcements')]
class Index extends Component
{
    public bool $formOpen = false;

    public ?int $editId = null;

    public string $title = '';

    public string $body = '';

    public string $dept = '';

    public string $until = '';

    public bool $important = false;

    /** The notice whose readers are shown in the pop-up. */
    public ?int $readersId = null;

    private function me(): Employee
    {
        return Auth::user()->employee;
    }

    private function mayPost(): bool
    {
        return Announcements::canPost($this->me());
    }

    public function markRead(int $id): void
    {
        $me = $this->me();
        Announcements::markRead($me, Announcement::current()->for($me)->findOrFail($id));
    }

    public function markAll(): void
    {
        $me = $this->me();
        foreach (Announcements::unread($me) as $a) {
            Announcements::markRead($me, $a);
        }
        $this->dispatch('toast', message: 'All marked as read');
    }

    public function openNew(): void
    {
        abort_unless($this->mayPost(), 403);
        $this->reset('editId', 'title', 'body', 'dept', 'until', 'important');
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
        ], ['title.required' => 'Give the notice a short title.', 'body.required' => 'Write the message.', 'until.after_or_equal' => 'The end date cannot be in the past.'], ['until' => 'end date']);
        $data = ['title' => trim($this->title), 'body' => trim($this->body), 'department_id' => $this->dept !== '' ? (int) $this->dept : null, 'show_until' => $this->until ?: null, 'important' => $this->important];
        if ($this->editId) {
            $a = Announcement::live()->findOrFail($this->editId);
            $a->update($data);
            Audit::record('Announcement Edited', $a->title);
        } else {
            $a = Announcement::create($data + ['created_by' => $this->me()->id]);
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

    public function showReaders(int $id): void
    {
        abort_unless($this->mayPost(), 403);
        $this->readersId = Announcement::live()->findOrFail($id)->id;
    }

    public function closeReaders(): void
    {
        $this->readersId = null;
    }

    public function render()
    {
        $me = $this->me();
        $manage = $this->mayPost();
        $read = Announcements::readIds($me);
        $list = $manage
            ? Announcement::live()->with(['author', 'department'])->withCount('reads')->orderByDesc('important')->orderByDesc('id')->get()
            : Announcements::current($me);
        $stats = [];
        if ($manage) {
            foreach ($list as $a) {
                $stats[$a->id] = ['total' => $a->audience()->count()];
            }
        }
        $readers = null;
        if ($this->readersId && ($ra = Announcement::live()->find($this->readersId))) {
            $reads = $ra->reads()->get()->keyBy('employee_id');
            $people = $ra->audience()->with('department')->orderBy('name')->get();
            $readers = ['a' => $ra, 'read' => $people->filter(fn ($p) => $reads->has($p->id))->map(fn ($p) => [$p, $reads[$p->id]->read_at])->values(), 'not' => $people->reject(fn ($p) => $reads->has($p->id))->values()];
        }

        return view('livewire.announcements.index', [
            'me' => $me, 'manage' => $manage, 'list' => $list, 'read' => $read, 'stats' => $stats, 'readers' => $readers,
            'departments' => $manage ? Department::where('code', '!=', 'EXEC')->orderBy('name')->get() : collect(),
            'unread' => Announcements::unreadCount($me),
        ]);
    }
}
