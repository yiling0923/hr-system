<div>
    <div class="top"><div><h1>Onboarding &amp; Exit</h1><p class="sub">New joiners and leavers, and their checklists. When every task is ticked, the checklist completes by itself.</p></div></div>
    <div class="tabs">
        <a class="{{ $tab === 'onboarding' ? 'on' : '' }}" wire:click="$set('tab', 'onboarding')">Onboarding <span class="muted small">{{ $open->count() }}</span></a>
        <a class="{{ $tab === 'exit' ? 'on' : '' }}" wire:click="$set('tab', 'exit')">Exit <span class="muted small">{{ $exitsOpen->count() }}</span></a>
    </div>

    @if ($tab === 'exit')
        @forelse ($exitsOpen as $x)
            @php $e = $x->employee; $n = $x->tasks->whereNotNull('done_at')->count(); $t = $x->tasks->count(); @endphp
            <div class="card" style="margin-bottom:14px;{{ $focus === $e->code ? 'border-color:var(--pri);box-shadow:0 0 0 3px var(--pri-l)' : '' }}" wire:key="ex{{ $x->id }}">
                <div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap;margin-bottom:10px">
                    <x-avatar :employee="$e" />
                    <div style="flex:1;min-width:200px"><b>{{ $e->name }}</b> <span class="idc">{{ $e->code }}</span>
                        <div class="small muted">{{ $x->reason }} · last working day {{ $x->last_working_day->format('j M y') }} · {{ $e->status->value }}</div></div>
                    <div style="min-width:160px"><div class="small muted" style="margin-bottom:4px">{{ $n }} of {{ $t }} done</div><div class="bar2"><i style="width:{{ $t ? max(3, $n / $t * 100) : 0 }}%"></i></div></div>
                    @if ($me->canView($e))<a class="btn sm" href="{{ route('people.show', $e) }}">Open Profile</a>@endif
                </div>
                <div class="grid g2" style="gap:6px 24px">
                    @foreach ($x->tasks as $task)
                        @if ($canTick)
                            <label class="chk" style="padding:6px 0"><input type="checkbox" @checked($task->done_at) wire:click="toggleExit({{ $task->id }})"> <span style="{{ $task->done_at ? 'text-decoration:line-through;color:var(--muted)' : '' }}">{{ $task->title }}</span></label>
                        @else
                            <div style="padding:6px 0;display:flex;gap:8px;align-items:center">@if ($task->done_at)<x-ic name="check" :size="15" style="color:var(--green)" />@else<span style="width:15px;height:15px;border:1.5px solid var(--line);border-radius:4px;display:inline-block"></span>@endif <span style="{{ $task->done_at ? 'color:var(--muted)' : '' }}">{{ $task->title }}</span></div>
                        @endif
                    @endforeach
                </div>
            </div>
        @empty
            <div class="card"><div class="empty"><x-ic name="check" :size="28" /><br>Nobody is leaving right now.</div></div>
        @endforelse
        @if ($exitsDone->isNotEmpty())
            <h3 style="margin:22px 0 10px">Completed</h3>
            <div class="card"><div class="tw"><table>
                <thead><tr><th>Name</th><th>ID</th><th>Department</th><th>Reason</th><th>Last Day</th></tr></thead>
                <tbody>@foreach ($exitsDone as $x)@php $e = $x->employee; @endphp<tr wire:key="exd{{ $x->id }}"><td><span class="who"><x-avatar :employee="$e" /><b>{{ $e->name }}</b></span></td><td class="idc">{{ $e->code }}</td><td>{{ $e->department->name }}</td><td>{{ $x->reason }}</td><td>{{ $x->last_working_day->format('j M y') }}</td></tr>@endforeach</tbody>
            </table></div></div>
        @endif
    @else

    @forelse ($open as $o)
        @php $e = $o->employee; $n = $o->tasks->whereNotNull('done_at')->count(); $t = $o->tasks->count(); @endphp
        <div class="card" style="margin-bottom:14px;{{ $focus === $e->code ? 'border-color:var(--pri);box-shadow:0 0 0 3px var(--pri-l)' : '' }}" wire:key="ob{{ $o->id }}">
            <div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap;margin-bottom:10px">
                <x-avatar :employee="$e" />
                <div style="flex:1;min-width:200px">
                    <b>{{ $e->name }}</b> <span class="idc">{{ $e->code }}</span>
                    <div class="small muted">{{ $e->level->value }} · {{ $e->department->name }} · starts {{ $e->joined_on?->format('j M y') }} · {{ $e->status->value }}</div>
                </div>
                <div style="min-width:160px"><div class="small muted" style="margin-bottom:4px">{{ $n }} of {{ $t }} done</div><div class="bar2"><i style="width:{{ $t ? max(3, $n / $t * 100) : 0 }}%"></i></div></div>
                @if ($me->canView($e))<a class="btn sm" href="{{ route('people.show', $e) }}">Open Profile</a>@endif
            </div>
            @php $sent = $o->tasks->firstWhere('key', 'form_sent')?->done_at; $signed = $o->tasks->firstWhere('key', 'form_signed')?->done_at; @endphp
            @if ($canTick && ! $signed)
                <div class="note blue" style="margin-bottom:12px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                    <span><b>Employee information form:</b> {{ ! $sent ? 'step 1 of 3, e-mail them a private link to fill in and sign it online (or send the blank form on paper).' : 'step 2 of 3, when it comes back, online or on paper, check and save it.' }}</span>
                    @if (\App\Models\DocumentTemplate::where('slug', 'employee-information-form')->exists())<a class="btn sm" href="{{ route('templates.download', 'employee-information-form') }}"><x-ic name="download" :size="14" />Blank Form</a>@endif
                    @php $fs = \App\Support\FormLinks::current($e); @endphp
                    @if ($fs && $fs->status !== 'Accepted')<span class="badge {{ $fs->badge() }}">{{ $fs->label() }}</span>@endif
                    @if ($fs && $fs->status === 'Submitted')<a class="btn sm pri" href="{{ route('people.information', $e) }}"><x-ic name="eye" :size="14" />Review And Accept</a>
                    @else
                        <button type="button" class="btn sm {{ $fs ? '' : 'pri' }}" wire:click="sendFormLink({{ $o->id }})" wire:confirm="E-mail {{ $e->name }} a private link to fill in and sign the form online?"><x-ic name="mail" :size="14" />{{ $fs ? 'Send New Link' : 'Send Form Link' }}</button>
                        @if (! $sent)<button type="button" class="btn sm" wire:click="markFormSent({{ $o->id }})">Mark As Sent (Paper)</button>@else<a class="btn sm" href="{{ route('people.information', $e) }}"><x-ic name="edit" :size="14" />Fill In For Them</a>@endif
                    @endif
                </div>
            @endif
            <div class="grid g2" style="gap:6px 24px">
                @foreach ($o->tasks as $task)
                    @if ($canTick)
                        <label class="chk" style="padding:6px 0"><input type="checkbox" @checked($task->done_at) wire:click="toggle({{ $task->id }})"> <span style="{{ $task->done_at ? 'text-decoration:line-through;color:var(--muted)' : '' }}">{{ $task->title }}</span></label>
                    @else
                        <div style="padding:6px 0;display:flex;gap:8px;align-items:center">@if ($task->done_at)<x-ic name="check" :size="15" style="color:var(--green)" />@else<span style="width:15px;height:15px;border:1.5px solid var(--line);border-radius:4px;display:inline-block"></span>@endif <span style="{{ $task->done_at ? 'color:var(--muted)' : '' }}">{{ $task->title }}</span></div>
                    @endif
                @endforeach
            </div>
        </div>
    @empty
        <div class="card"><div class="empty"><x-ic name="check" :size="28" /><br>No one is being onboarded right now.</div></div>
    @endforelse

    @if ($done->isNotEmpty())
        <h3 style="margin:22px 0 10px">Completed</h3>
        <div class="card"><div class="tw"><table>
            <thead><tr><th>Name</th><th>ID</th><th>Department</th><th>Started</th><th>Completed</th></tr></thead>
            <tbody>@foreach ($done as $o)@php $e = $o->employee; @endphp
                <tr wire:key="od{{ $o->id }}"><td><span class="who"><x-avatar :employee="$e" /><b>{{ $e->name }}</b></span></td><td class="idc">{{ $e->code }}</td><td>{{ $e->department->name }}</td><td>{{ $e->joined_on?->format('j M y') }}</td><td>{{ $o->completed_at?->format('j M y') }}</td></tr>
            @endforeach</tbody>
        </table></div></div>
    @endif
    @endif
</div>
