<div>
    <div class="top">
        <div>
            <h1>Audit History</h1>
            <p class="sub">{{ $seesAll ? 'Every action in the system, newest first.' : 'Entries about your own record.' }} Entries can never be edited or deleted.</p>
        </div>
    </div>
    <div class="card">
        <div class="tb">
            <div class="sbx"><x-ic name="search" :size="17" /><input wire:model.live.debounce.250ms="search" placeholder="Search by actor, action, target or detail…" autocomplete="off"></div>
            <div class="tbf">
                <select wire:model.live="actionFilter" class="{{ $actionFilter ? 'act' : '' }}">
                    <option value="">All Actions</option>
                    @foreach ($actions as $a)<option value="{{ $a }}">{{ $a }}</option>@endforeach
                </select>
                @if ($seesAll)
                    <select wire:model.live="by" class="{{ $by ? 'act' : '' }}">
                        <option value="">All People</option>
                        @foreach ($people as $p)<option value="{{ $p }}">{{ $p }}</option>@endforeach
                    </select>
                @endif
                @if ($filtered)<button type="button" class="btn sm" wire:click="clearFilters"><x-ic name="x" :size="14" />Clear Filters</button>@endif
                <span class="cnt">{{ $total }} {{ $total === 1 ? 'Entry' : 'Entries' }}</span>
            </div>
        </div>
        <div class="tw">
            <table>
                <thead><tr><th>ID</th><th>Time</th><th>By</th><th>Action</th><th>Target</th><th>Detail</th></tr></thead>
                <tbody>
                @forelse ($logs as $l)
                    <tr>
                        <td class="idc">AU-{{ str_pad($l->id, 4, '0', STR_PAD_LEFT) }}</td>
                        <td style="white-space:nowrap">{{ $l->created_at->format('j M y · H:i') }}</td>
                        <td>{{ $l->actor_name }}<br><span class="muted small">{{ $l->actor_role }}</span></td>
                        <td><span class="badge {{ preg_match('/reject|fail|exit|cancel|remove|not passed/i', $l->action) ? 'b-red' : (preg_match('/approve|hire|confirm|promot|convert/i', $l->action) ? 'b-green' : 'b-blue') }}">{{ $l->action }}</span></td>
                        <td>{{ $l->target ?? '—' }}</td>
                        <td class="small">{{ $redact($l) ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">No entries</td></tr>
                @endforelse
                </tbody>
            </table>
            @if ($total > $logs->count())<div class="small muted" style="padding:8px">Showing the newest {{ $logs->count() }} of {{ $total }}. Use search or the filters to narrow.</div>@endif
        </div>
    </div>
</div>
