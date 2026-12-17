<div>
    <div class="top"><div><h1>Onboarding</h1><p class="sub">New joiners and their checklists. When every task is ticked, onboarding completes by itself.</p></div></div>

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
</div>
