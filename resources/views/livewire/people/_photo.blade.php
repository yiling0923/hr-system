{{-- Profile picture block: round photo, Upload button, Remove link. Needs $e, $photo, $photo_pending; $hr = true on the HR page. --}}
<div class="phb">
    <div class="phb-img">
        @if ($photo && ! $errors->has('photo'))
            <img src="{{ $photo->temporaryUrl() }}" alt="">
        @elseif ($hr && $e->photo_path && ! $removePhoto)
            <img src="{{ route('people.photo', $e->code) }}" alt="">
        @else
            <span class="av" style="{{ $e->avatarStyle() }}">{{ $e->initials() }}</span>
        @endif
    </div>
    <label class="btn sm phb-btn" for="photo-input"><x-ic name="plus" :size="14" />{{ $photo || ($hr && $e->photo_path && ! $removePhoto) || $photo_pending ? 'Change Photo' : 'Upload Photo' }}</label>
    <input id="photo-input" type="file" wire:model="photo" accept=".jpg,.jpeg,.png,.webp" hidden>
    @if ($hr && $e->photo_path && ! $photo)
        <button type="button" class="rm" wire:click="$toggle('removePhoto')">{{ $removePhoto ? 'Keep Current Photo' : '× Remove' }}</button>
    @endif
    <div wire:loading wire:target="photo" class="muted small">Uploading…</div>
    @if ($photo_pending && ! $photo)<div class="muted small phb-note">{{ $hr ? 'Uploaded by the employee. Used when you save.' : 'Picture uploaded.' }}</div>@endif
    @error('photo')<div class="ferr" style="max-width:130px;text-align:center">{{ $message }}</div>@enderror
</div>
