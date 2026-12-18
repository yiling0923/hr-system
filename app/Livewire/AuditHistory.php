<?php

namespace App\Livewire;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;

class AuditHistory extends Component
{
    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'action', except: '')]
    public string $actionFilter = '';

    #[Url(as: 'by', except: '')]
    public string $by = '';

    public function clearFilters(): void
    {
        $this->reset('search', 'actionFilter', 'by');
    }

    public function render()
    {
        $me = Auth::user()->employee;
        $base = AuditLog::visibleTo($me);

        $q = (clone $base)->with('employee')
            ->when($this->actionFilter, fn ($q) => $q->where('action', $this->actionFilter))
            ->when($this->by, fn ($q) => $q->where('actor_name', $this->by))
            ->when($this->search, function ($q) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $this->search).'%';
                $q->where(fn ($w) => $w->where('actor_name', 'like', $like)->orWhere('action', 'like', $like)
                    ->orWhere('target', 'like', $like)->orWhere('detail', 'like', $like));
            })
            ->orderByDesc('id');
        $total = (clone $q)->count();
        $logs = $q->limit(150)->get();

        return view('livewire.audit-history', [
            'logs' => $logs, 'total' => $total, 'redact' => fn ($l) => $l->employee && ! $me->canSeeSensitive($l->employee) ? preg_replace('/salary:? [\d,.]+ → [\d,.]+/i', 'salary changed', (string) $l->detail) : $l->detail,
            'seesAll' => $me->seesAll(),
            'actions' => (clone $base)->distinct()->orderBy('action')->pluck('action'),
            'people' => (clone $base)->distinct()->orderBy('actor_name')->pluck('actor_name'),
            'filtered' => $this->search !== '' || $this->actionFilter !== '' || $this->by !== '',
        ]);
    }
}
