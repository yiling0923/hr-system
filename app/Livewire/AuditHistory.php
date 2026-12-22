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

    #[Url(except: '')]
    public string $result = '';

    /** Ticked rows (ids) for the bulk bar. */
    public array $selected = [];

    public function clearFilters(): void
    {
        $this->reset('search', 'actionFilter', 'by', 'result', 'selected');
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    /** The rows this person may see, with the current filters applied. */
    private function query()
    {
        $me = Auth::user()->employee;

        return AuditLog::visibleTo($me)->with('employee')
            ->when($this->actionFilter, fn ($q) => $q->where('action', $this->actionFilter))
            ->when($this->by, fn ($q) => $q->where('actor_name', $this->by))
            ->when(in_array($this->result, ['Success', 'Failed'], true), fn ($q) => $q->where('outcome', $this->result))
            ->when($this->search, function ($q) {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $this->search).'%';
                $q->where(fn ($w) => $w->where('actor_name', 'like', $like)->orWhere('action', 'like', $like)
                    ->orWhere('target', 'like', $like)->orWhere('detail', 'like', $like)->orWhere('error', 'like', $like));
            })
            ->orderByDesc('id');
    }

    private function redact(AuditLog $l): ?string
    {
        $me = Auth::user()->employee;

        return $l->employee && ! $me->canSeeSensitive($l->employee) ? preg_replace('/salary:? [\d,.]+ → [\d,.]+/i', 'salary changed', (string) $l->detail) : $l->detail;
    }

    /** One entry as plain data (used by the JSON export). */
    private function row(AuditLog $l): array
    {
        return [
            'id' => 'AU-'.str_pad((string) $l->id, 4, '0', STR_PAD_LEFT), 'time' => $l->created_at->toIso8601String(), 'result' => $l->outcome,
            'by' => $l->actor_name, 'role' => $l->actor_role, 'action' => $l->action, 'target' => $l->target, 'about' => $l->employee?->code,
            'detail' => $this->redact($l), 'error' => $l->error, 'page' => $l->url, 'ip' => $l->ip,
        ];
    }

    /** Rows for an action: the ticked ones, or everything the filters show (up to 5000). */
    private function chosen(bool $onlyFailed = false)
    {
        $q = $this->query();
        if ($this->selected) {
            $q->whereIn('id', array_map('intval', $this->selected));
        }
        if ($onlyFailed) {
            $q->where('outcome', 'Failed');
        }

        return $q->limit(5000)->get();
    }

    public function exportJson()
    {
        $me = Auth::user()->employee;
        $rows = $this->chosen()->map(fn ($l) => $this->row($l))->values();
        \App\Support\Audit::record('Audit History Exported', 'JSON', $rows->count().' entries'.($this->selected ? ' (ticked rows)' : ' (current filters)'), null);
        $json = json_encode(['exported_at' => now()->toIso8601String(), 'exported_by' => $me->name, 'count' => $rows->count(), 'entries' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return response()->streamDownload(fn () => print ($json), 'audit-history-'.now()->format('Ymd-His').'.json', ['Content-Type' => 'application/json']);
    }

    /** A ready-to-paste problem report for an AI helper: the ticked rows, or the failed rows shown, or one row. */
    public function copyForAi(?int $id = null): void
    {
        $rows = $id ? $this->query()->where('id', $id)->get() : $this->chosen(true);
        if ($rows->isEmpty()) {
            $this->dispatch('toast', message: 'No failed entries to copy', error: true);

            return;
        }
        $out = ["Problem report from the LN HR system (Laravel 13, Livewire 4, PHP 8.3). Please find the likely cause and suggest a fix.", ''];
        foreach ($rows->take(20) as $l) {
            $r = $this->row($l);
            $out[] = '--- '.$r['id'].' · '.$r['result'].' · '.$l->created_at->format('j M Y H:i');
            foreach (['action' => 'Action', 'by' => 'By', 'role' => 'Role', 'target' => 'Target', 'page' => 'Page', 'error' => 'Error', 'detail' => 'Detail'] as $k => $label) {
                if (! empty($r[$k])) {
                    $out[] = $label.': '.$r[$k];
                }
            }
            $out[] = '';
        }
        if ($rows->count() > 20) {
            $out[] = '(+'.($rows->count() - 20).' more not included)';
        }
        $this->dispatch('copy-text', text: implode("\n", $out), note: $rows->count().' '.($rows->count() === 1 ? 'entry' : 'entries').' copied for AI');
    }

    public function render()
    {
        $me = Auth::user()->employee;
        $base = AuditLog::visibleTo($me);
        $q = $this->query();
        $total = (clone $q)->count();
        $logs = $q->limit(150)->get();

        return view('livewire.audit-history', [
            'logs' => $logs, 'total' => $total, 'redact' => fn ($l) => $this->redact($l),
            'seesAll' => $me->seesAll(),
            'failedCount' => (clone $base)->where('outcome', 'Failed')->count(),
            'actions' => (clone $base)->distinct()->orderBy('action')->pluck('action'),
            'people' => (clone $base)->distinct()->orderBy('actor_name')->pluck('actor_name'),
            'filtered' => $this->search !== '' || $this->actionFilter !== '' || $this->by !== '' || $this->result !== '',
        ]);
    }
}
