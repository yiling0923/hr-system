<?php

namespace App\Livewire;

use App\Models\Candidate;
use App\Models\Document;
use App\Models\Employee;
use App\Support\Documents;
use App\Support\Nav;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

/** The Ctrl K search palette: pages, people, candidates and documents in one box. */
class Search extends Component
{
    public bool $open = false;

    public string $q = '';

    public int $sel = 0;

    #[On('open-palette')]
    public function show(): void
    {
        $this->open = true;
        $this->q = '';
        $this->sel = 0;
    }

    public function close(): void
    {
        $this->open = false;
    }

    public function updatedQ(): void
    {
        $this->sel = 0;
    }

    public function move(int $by): void
    {
        $n = count($this->results());
        $this->sel = $n ? max(0, min($n - 1, $this->sel + $by)) : 0;
    }

    public function runSelected(): mixed
    {
        return $this->run($this->sel);
    }

    public function run(int $i): mixed
    {
        $r = $this->results()[$i] ?? null;
        if (! $r) {
            return null;
        }
        $this->open = false;
        if ($r['type'] === 'peek') {
            $this->dispatch('peek', code: $r['arg']);

            return null;
        }

        return $this->redirect($r['arg'], navigate: false);
    }

    private static function norm(string $v): string
    {
        return str_replace([' ', '-'], '', mb_strtolower($v));
    }

    /** @return array<int, array{group: string, label: string, sub: string, icon: string, type: string, arg: string, person?: Employee}> */
    private function results(): array
    {
        $me = Auth::user()->employee;
        $s = mb_strtolower(trim($this->q));
        $out = [];

        $pages = [];
        foreach (Nav::for($me) as $g) {
            foreach ($g['items'] as $i) {
                $pages[] = ['label' => $i['label'], 'group' => $g['group'], 'icon' => $i['icon'], 'url' => route($i['route'], $i['params'] ?? [])];
            }
        }
        if ($s === '') {
            $out[] = ['group' => 'Quick Actions', 'label' => 'Request Leave', 'sub' => 'Time', 'icon' => 'calendar', 'type' => 'go', 'arg' => route('leave', ['request' => 1])];
            if ($me->canRecruit()) {
                $out[] = ['group' => 'Quick Actions', 'label' => 'Add Candidate', 'sub' => 'Hiring', 'icon' => 'userplus', 'type' => 'go', 'arg' => route('candidates.create')];
            }
        }
        foreach (array_slice(array_values(array_filter($pages, fn ($p) => $s === '' || str_contains(mb_strtolower($p['label']), $s) || str_contains(mb_strtolower($p['group']), $s))), 0, $s === '' ? 14 : 6) as $p) {
            $out[] = ['group' => 'Pages', 'label' => $p['label'], 'sub' => $p['group'], 'icon' => $p['icon'], 'type' => 'go', 'arg' => $p['url']];
        }
        if ($s === '') {
            return $out;
        }

        $n = self::norm($s);
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $n).'%';
        $raw = fn ($col) => "lower(replace(replace(coalesce($col,''), ' ', ''), '-', ''))";
        $people = Employee::with('department')->where('status', '!=', 'Exited')->where(function ($w) use ($raw, $like, $me, $s) {
            $w->whereRaw($raw('name').' like ?', [$like])->orWhereRaw($raw('code').' like ?', [$like])->orWhereRaw($raw('work_email').' like ?', [$like])
                ->orWhereHas('department', fn ($d) => $d->whereRaw($raw('name').' like ?', [$like]))->orWhereRaw($raw('level').' like ?', [$like]);
            if ($me->seesAll()) {
                $w->orWhereRaw($raw('personal_email').' like ?', [$like])->orWhere('id_number_hash', hash_hmac('sha256', Employee::normaliseId($s), config('app.key')));
            }
        })->orderBy('name')->limit(6)->get();
        foreach ($people as $e) {
            $dup = $e->sameNameAs()->isNotEmpty();
            $out[] = ['group' => 'People', 'label' => $e->name, 'sub' => $e->code.' · '.$e->level->value.' · '.$e->department->name.($dup && $me->canSeeSensitive($e) && $e->id_number ? ' · IC …'.substr(preg_replace('/[^A-Za-z0-9]/', '', $e->id_number), -4) : ''), 'icon' => 'users', 'type' => 'peek', 'arg' => $e->code, 'person' => $e];
        }
        if ($me->canRecruit()) {
            foreach (Candidate::with('opening')->where(fn ($w) => $w->whereRaw($raw('name').' like ?', [$like])->orWhereRaw($raw('code').' like ?', [$like]))->limit(8)->get() as $c) {
                if ($me->canViewCandidate($c)) {
                    $out[] = ['group' => 'Candidates', 'label' => $c->name, 'sub' => $c->code.' · '.($c->stage->value ?? $c->stage).' · '.($c->opening->title ?? ''), 'icon' => 'users', 'type' => 'go', 'arg' => route('candidates.show', $c->code)];
                }
            }
        }
        foreach (Document::with('employee')->whereHas('employee', fn ($w) => $w->whereRaw($raw('name').' like ?', [$like]))->orWhereRaw($raw('title').' like ?', [$like])->orWhereRaw($raw('type').' like ?', [$like])->limit(12)->get() as $d) {
            if ($d->employee && Documents::canView($me, $d->employee)) {
                $out[] = ['group' => 'Documents', 'label' => $d->type.' — '.$d->employee->name, 'sub' => $d->file_name, 'icon' => 'file', 'type' => 'go', 'arg' => route('documents.person', $d->employee)];
            }
        }

        return $out;
    }

    public function render()
    {
        return view('livewire.search', ['results' => $this->open ? $this->results() : []]);
    }
}
