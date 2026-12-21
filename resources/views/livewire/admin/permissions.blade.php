<div>
    <div class="top">
        <div><h1>Permissions</h1><p class="sub">Who may do the main things. Tick a role to allow it. Changes apply straight away and are recorded in the audit history.</p></div>
        <div style="display:flex;gap:8px">
            <button type="button" class="btn" wire:click="resetDefaults" wire:confirm="Put every rule back to the original setting?">Reset To Defaults</button>
            <button type="button" class="btn pri" wire:click="save">Save Changes</button>
        </div>
    </div>

    <div class="card">
        <div class="tw">
            <table class="perm-t">
                <thead><tr><th>Rule</th>@foreach ($roles as $label)<th class="c">{{ $label }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach ($defs as $key => [$label, $help, $applies])
                    <tr wire:key="r{{ $key }}">
                        <td><b>{{ $label }}</b><div class="muted small">{{ $help }}</div></td>
                        @foreach ($roles as $r => $rl)
                            <td class="c">
                                @if (in_array($r, $applies, true))
                                    <label class="perm-sw"><input type="checkbox" value="{{ $r }}" wire:model="rules.{{ str_replace('.', '_', $key) }}"><span></span></label>
                                @else
                                    <span class="muted">–</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="card" style="margin-top:12px;padding:14px 18px">
        <h3 style="margin:0 0 8px;font-size:15px">Always True (Cannot Be Changed)</h3>
        <ul class="perm-locked">
            @foreach ($locked as $l)<li><x-ic name="shield" :size="14" />{{ $l }}</li>@endforeach
        </ul>
    </div>
</div>
