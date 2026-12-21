{{-- one interviewer's scorecard: overall, each score as a bar, the language levels, and the notes --}}
@php $initials = strtoupper(mb_substr(trim($sc->employee->name), 0, 1).mb_substr(trim(strrchr(' '.trim($sc->employee->name), ' ')), 1, 1)); @endphp
<div class="sc2">
    <div class="sc2-h">
        <span class="sc2-av">{{ $initials }}</span>
        <div style="flex:1;min-width:0"><b>{{ $sc->employee->name }}</b><div class="muted small">{{ $sc->employee->roleLabel() }} · scorecard @if ($sc->recommendation) · {{ $sc->recommendation }}@endif</div></div>
        <div class="sc2-o"><b>{{ number_format($sc->scores ? array_sum($sc->scores) / max(1, count($sc->scores)) : $sc->score, 1) }}</b><small>Overall / 5</small></div>
    </div>
    @if ($sc->scores || $sc->languages)
        <div class="sc2-g">
            @if ($sc->scores)
                <div>
                    <div class="sc2-t">Scores</div>
                    @foreach (\App\Models\InterviewScorecard::CRITERIA as $k => $label)
                        @if (isset($sc->scores[$k]))
                            <div class="sc2-b"><span>{{ $label }}</span><div><i style="width:{{ $sc->scores[$k] * 20 }}%"></i></div><b>{{ $sc->scores[$k] }}/5</b></div>
                        @endif
                    @endforeach
                </div>
            @endif
            @if ($sc->languages)
                <div>
                    <div class="sc2-t">Languages</div>
                    @foreach ($sc->languages as $lang => $lv)
                        <div class="sc2-l"><span>{{ $lang }}</span><div>@for ($i = 1; $i <= 5; $i++)<i class="{{ $i <= $lv ? 'on' : '' }}"></i>@endfor</div><b>{{ $lv }}</b></div>
                    @endforeach
                </div>
            @endif
        </div>
    @endif
    @if ($sc->comment)
        <div class="sc2-t" style="margin-top:12px">Notes</div>
        <div class="sc2-n">{{ $sc->comment }}</div>
    @endif
</div>
