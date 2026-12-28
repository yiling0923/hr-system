@if ($editNotes)<textarea wire:model="noteDraft.{{ $k }}" rows="3" maxlength="700" class="note-ta"></textarea>@error("noteDraft.$k")<div class="ferr">{{ $message }}</div>@enderror
@else{!! \App\Support\PolicyText::html(\App\Support\PolicyText::items('claims.'.$k, [['t' => null, 'x' => $noteDefaults[$k]]])[0]['x'], ['window' => $window]) !!}@endif
