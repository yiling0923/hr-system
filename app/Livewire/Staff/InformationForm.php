<?php

namespace App\Livewire\Staff;

use App\Livewire\Concerns\InformationFormFields;
use App\Models\FormSubmission;
use App\Support\FormLinks;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;

/** The staff's own page, opened from the private link. No sign-in: the link is the key. */
class InformationForm extends Component
{
    use InformationFormFields;
    use WithFileUploads;

    public $photo = null;

    public string $token = '';

    public bool $valid = false;

    public string $signed_name = '';

    public bool $agree = false;

    public ?string $notice = null;

    public function mount(string $token): void
    {
        $this->token = $token;
        $s = FormLinks::find($token);
        if (! $s || $s->status === 'Cancelled' || $s->status === 'Accepted' || ($s->status !== 'Submitted' && ! $s->isOpen())) {
            return;
        }
        $this->valid = true;
        $e = $s->employee;
        $this->nationality = $e->nationality;
        $this->date_of_birth = $e->date_of_birth?->format('Y-m-d') ?? '';
        $this->available_on = $e->joined_on?->format('Y-m-d') ?? '';
        $this->jobs = [self::blankJob()];
        $this->references = [self::blankRef()];
        $this->edu = [self::blankEdu()];
        if (is_array($s->payload)) {
            $this->fillForm($s->payload);
        }
    }

    public function updatedPhoto(): void
    {
        $s = $this->submission();
        if (! $s || ! $s->isOpen()) {
            return;
        }
        $this->validate(['photo' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:3072']], ['photo.image' => 'The picture must be a JPG, PNG or WebP image.', 'photo.mimes' => 'The picture must be a JPG, PNG or WebP image.', 'photo.max' => 'The picture must be 3 MB or smaller.']);
        if ($this->photo_pending && Storage::disk('local')->exists($this->photo_pending) && str_starts_with($this->photo_pending, 'employee-photos/pending-'.$s->employee->code.'-')) {
            Storage::disk('local')->delete($this->photo_pending);
        }
        $this->photo_pending = $this->photo->storeAs('employee-photos', 'pending-'.$s->employee->code.'-'.bin2hex(random_bytes(6)).'.'.strtolower($this->photo->getClientOriginalExtension() ?: 'jpg'), 'local');
    }

    private function submission(): ?FormSubmission
    {
        return FormLinks::find($this->token);
    }

    public function saveDraft(): void
    {
        $s = $this->submission();
        try {
            FormLinks::saveDraft($s, $this->formData());
        } catch (ValidationException $e) {
            $this->notice = collect($e->errors())->flatten()->first();

            return;
        }
        $this->notice = 'Draft saved. You can close this page and come back with the same link.';
    }

    public function submit(): void
    {
        $s = $this->submission();
        $this->notice = null;
        $this->tidyForm();
        $this->validate($this->formRules() + ['signed_name' => ['required'], 'agree' => ['accepted']], $this->formMessages() + ['signed_name.required' => 'Type your full name to sign.', 'agree.accepted' => 'Tick the box to confirm the information is true and complete.'], $this->formAttributes());
        try {
            FormLinks::submit($s, $this->formData(), $this->signed_name, $this->agree, request()->ip());
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $msgs) {
                $this->addError(in_array($field, ['signed_name', 'agree'], true) ? $field : 'signed_name', $msgs[0]);
            }

            return;
        }
    }

    public function render()
    {
        $s = $this->valid ? $this->submission() : null;

        return view('livewire.staff.information-form', ['s' => $s, 'e' => $s?->employee, 'banks' => self::BANKS, 'kinds' => self::KINDS, 'locked' => $s && $s->status === 'Submitted'])->layout('components.layouts.guest');
    }
}
