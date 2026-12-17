<?php

namespace App\Livewire\Staff;

use App\Livewire\Concerns\InformationFormFields;
use App\Models\FormSubmission;
use App\Support\FormLinks;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/** The staff's own page, opened from the private link. No sign-in: the link is the key. */
class InformationForm extends Component
{
    use InformationFormFields;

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
        for ($i = 1; $i <= 3; $i++) {
            $this->jobs['j'.$i] = ['employer' => '', 'title' => '', 'email' => '', 'phone' => '', 'address' => '', 'start_pay' => '', 'end_pay' => '', 'from' => '', 'to' => '', 'duties' => '', 'reason_left' => ''];
            $this->references['r'.$i] = ['name' => '', 'relationship' => '', 'company' => '', 'title' => '', 'email' => '', 'phone' => ''];
        }
        foreach (array_keys(self::KINDS) as $k) {
            $this->edu[$k] = ['school' => '', 'location' => '', 'from' => '', 'to' => '', 'graduated' => 'yes', 'certificate' => ''];
        }
        if (is_array($s->payload)) {
            $this->fillForm($s->payload);
        }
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
