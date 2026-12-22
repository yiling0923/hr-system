<div>
    <div class="top">
        <div>
            <h1>Audit History</h1>
            <p class="sub">{{ $seesAll ? 'Every action in the system, newest first.' : 'Entries about your own record.' }} Entries can never be edited or deleted.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            @if ($failedCount && $seesAll)<button type="button" class="btn" wire:click="copyForAi"><x-ic name="copy" :size="15" />Copy Failed For AI</button>@endif
            <button type="button" class="btn pri" wire:click="exportJson"><x-ic name="download" :size="15" />Export JSON</button>
        </div>
    </div>
    <div class="card">
        <div class="tb">
            <div class="sbx"><x-ic name="search" :size="17" /><input wire:model.live.debounce.250ms="search" placeholder="Search by actor, action, target or detail…" autocomplete="off"></div>
            <div class="tbf">
                <select wire:model.live="result" class="{{ $result ? 'act' : '' }}">
                    <option value="">All Results</option>
                    <option value="Success">Success</option>
                    <option value="Failed">Failed @if ($failedCount)({{ $failedCount }})@endif</option>
                </select>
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
        @if (count($selected))
            <div class="bulkbar"><b>{{ count($selected) }} Selected</b>
                <button type="button" class="btn sm" wire:click="exportJson"><x-ic name="download" :size="14" />Export JSON</button>
                @if ($seesAll)<button type="button" class="btn sm" wire:click="copyForAi"><x-ic name="copy" :size="14" />Copy Failed For AI</button>@endif
                <button type="button" class="btn sm" wire:click="clearSelection"><x-ic name="x" :size="14" />Clear</button>
                <span class="muted small" style="margin-left:auto">The history itself can never be edited or deleted.</span></div>
        @endif
        <div class="tw">
            <table>
                <thead><tr><th style="width:28px"><input type="checkbox" wire:click="$set('selected', {{ count($selected) ? '[]' : json_encode($logs->pluck('id')->map(fn ($i) => (string) $i)->all()) }})" @checked(count($selected) && count($selected) >= $logs->count())></th><th>ID</th><th>Time</th><th>Result</th><th>By</th><th>Action</th><th>Target</th><th>Detail</th><th></th></tr></thead>
                <tbody>
                @forelse ($logs as $l)
                    <tr wire:key="au{{ $l->id }}" @if ($l->failed()) style="background:#fff1f1" @endif>
                        <td><input type="checkbox" wire:model.live="selected" value="{{ $l->id }}"></td>
                        <td class="idc">AU-{{ str_pad($l->id, 4, '0', STR_PAD_LEFT) }}</td>
                        <td style="white-space:nowrap">{{ $l->created_at->format('j M y · H:i') }}</td>
                        <td>@if ($l->failed())<span class="badge b-red">Failed</span>@else<span class="badge b-green">Success</span>@endif</td>
                        <td>{{ $l->actor_name }}<br><span class="muted small">{{ $l->actor_role }}</span></td>
                        <td><span class="badge {{ $l->failed() || preg_match('/reject|fail|exit|cancel|remove|not passed/i', $l->action) ? 'b-red' : (preg_match('/approve|hire|confirm|promot|convert/i', $l->action) ? 'b-green' : 'b-blue') }}">{{ $l->action }}</span></td>
                        <td>{{ $l->target ?? '—' }}</td>
                        <td class="small">{{ $redact($l) ?? '—' }}@if ($l->error)<div style="color:#b42318;margin-top:2px">{{ $l->error }}</div>@endif</td>
                        <td>@if ($l->failed() && $seesAll)<button type="button" class="btn sm" wire:click="copyForAi({{ $l->id }})" data-tip="Copy this problem for AI"><x-ic name="copy" :size="13" />AI</button>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="empty">No entries</td></tr>
                @endforelse
                </tbody>
            </table>
            @if ($total > $logs->count())<div class="small muted" style="padding:8px">Showing the newest {{ $logs->count() }} of {{ $total }}. Use search or the filters to narrow.</div>@endif
        </div>
    </div>
</div>
