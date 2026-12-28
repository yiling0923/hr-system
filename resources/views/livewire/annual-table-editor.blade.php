<div class="annual-wrap">
    <div class="pe-h"><h3 style="margin:0">Annual Leave Days A Year</h3>@if ($hr && ! $editing)<button type="button" class="ibtn" wire:click="edit" data-tip="Edit Table"><x-ic name="edit" :size="15" /></button>@endif</div>
    @php $f = fn ($n) => rtrim(rtrim(number_format($n, 1), '0'), '.'); @endphp
    <div class="tw"><table class="rules-t nocards">
        <thead><tr><th data-nosort>Year Of Service</th><th data-nosort>Managerial</th><th data-nosort>Senior</th><th data-nosort>Junior</th></tr></thead>
        <tbody>
        @foreach (['2 Years & Below', '3 – 4 Years', '5 Years & Above'] as $i => $lab)
            <tr><td><b>{{ $lab }}</b></td>
                @foreach (['Managerial', 'Senior', 'Junior'] as $b)
                    <td>@if ($editing)<input class="atd" wire:model="draft.{{ $b }}.{{ $i }}" inputmode="decimal" maxlength="4" aria-label="{{ $b }}, {{ $lab }}"> days @error("draft.$b.$i")<div class="ferr">{{ $message }}</div>@enderror @else{{ $f($table[$b][$i]) }} days @endif</td>
                @endforeach
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @if ($editing)
        <div class="pe-act" style="margin-top:10px"><span class="small muted">Changes apply to everyone's balance straight away.</span><span style="flex:1"></span>
            @if ($custom)<button type="button" class="btn sm" wire:click="restore" wire:confirm="Go back to the original table?">Restore Original Table</button>@endif
            <button type="button" class="btn sm" wire:click="cancel">Cancel</button><button type="button" class="btn pri sm" wire:click="save">Save</button></div>
    @endif
</div>
