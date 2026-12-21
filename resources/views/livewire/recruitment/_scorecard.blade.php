{{-- one interviewer's scorecard: overall, each score, the languages and the notes --}}
<div class="sc" style="border-top:1px solid var(--line);margin-top:10px;padding-top:8px">
    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap"><b>{{ $sc->employee->name }}</b><span class="badge b-blue">Overall {{ $sc->score }}/5</span>@if ($sc->recommendation)<span class="badge {{ str_contains(strtolower($sc->recommendation), 'yes') ? 'b-green' : 'b-red' }}">{{ $sc->recommendation }}</span>@endif</div>
    @if ($sc->scores)
        <div class="sc-g">@foreach (\App\Models\InterviewScorecard::CRITERIA as $k => $label)@if (isset($sc->scores[$k]))<span><em>{{ $label }}</em><b>{{ $sc->scores[$k] }}/5</b></span>@endif @endforeach</div>
    @endif
    @if ($sc->languages)
        <div class="sc-g sc-l">@foreach ($sc->languages as $lang => $lv)<span><em>{{ $lang }}</em><b>{{ $lv }}/5</b></span>@endforeach</div>
    @endif
    @if ($sc->comment)<div class="sc-n">{{ $sc->comment }}</div>@endif
</div>
