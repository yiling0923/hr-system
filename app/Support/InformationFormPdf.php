<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\FormSubmission;

/** The employee information form as a PDF, made from what is saved on the record (A4, several pages). */
class InformationFormPdf
{
    private SimplePdf $p;

    private float $y = 0;

    private const M = 42.0;

    private const R = 553.0;

    private const DK = [27, 37, 64];

    private const GREY = [107, 122, 153];

    private const LN = [200, 209, 227];

    private int $page = 1;

    private Employee $e;

    public static function make(Employee $e, ?FormSubmission $sub = null): string
    {
        $e->loadMissing('details', 'education', 'previousJobs', 'references', 'department');
        $b = new self;
        $b->e = $e;
        $b->p = new SimplePdf;
        $b->build($sub);

        return $b->p->output();
    }

    private function head(): void
    {
        $this->p->text(self::M, 44, Company::name(), 15, true, 'left', self::DK)->text(self::R, 44, 'EMPLOYEE INFORMATION FORM', 12, true, 'right', self::DK);
        $this->p->text(self::M, 58, $this->e->name.'  ·  '.$this->e->code, 9, false, 'left', self::GREY)->text(self::R, 58, 'Page '.$this->page, 9, false, 'right', self::GREY);
        $this->p->line(self::M, 66, self::R, 66, 1.4, self::DK);
        $this->y = 86;
    }

    private function need(float $h): void
    {
        if ($this->y + $h > 800) {
            $this->p->newPage();
            $this->page++;
            $this->head();
        }
    }

    private function section(string $t): void
    {
        $this->need(40);
        $this->y += 6;
        $this->p->box(self::M, $this->y - 11, self::R - self::M, 18, [232, 238, 252]);
        $this->p->text(self::M + 6, $this->y + 2, $t, 10, true, 'left', self::DK);
        $this->y += 24;
    }

    /** @param list<array{0: string, 1: ?string}> $pairs two per line */
    private function pairs(array $pairs): void
    {
        foreach (array_chunk($pairs, 2) as $row) {
            $lines = 1;
            $cells = [];
            foreach ($row as $k => [$label, $val]) {
                $wrapped = $this->wrap((string) ($val === null || $val === '' ? '-' : $val), 168, 9.5);
                $cells[$k] = [$label, $wrapped];
                $lines = max($lines, count($wrapped));
            }
            $this->need(14 * $lines + 4);
            foreach ($cells as $k => [$label, $wrapped]) {
                $x = self::M + $k * 260;
                $this->p->text($x, $this->y, $label, 8.5, false, 'left', self::GREY);
                foreach ($wrapped as $i => $ln) {
                    $this->p->text($x + 88, $this->y + $i * 12, $ln, 9.5, true, 'left', self::DK);
                }
            }
            $this->y += 13 * $lines + 4;
        }
    }

    private function full(string $label, ?string $val): void
    {
        $lines = $this->wrap((string) ($val === null || $val === '' ? '-' : $val), 420, 9.5);
        $this->need(13 * count($lines) + 4);
        $this->p->text(self::M, $this->y, $label, 8.5, false, 'left', self::GREY);
        foreach ($lines as $i => $ln) {
            $this->p->text(self::M + 88, $this->y + $i * 12, $ln, 9.5, true, 'left', self::DK);
        }
        $this->y += 13 * count($lines) + 4;
    }

    /** @return list<string> */
    private function wrap(string $s, float $max, float $size): array
    {
        $out = [];
        foreach (preg_split('/\R/', $s) as $para) {
            $cur = '';
            foreach (preg_split('/\s+/', trim($para)) as $w) {
                $try = $cur === '' ? $w : $cur.' '.$w;
                if ($cur !== '' && SimplePdf::width($try, $size, true) > $max) {
                    $out[] = $cur;
                    $cur = $w;
                } else {
                    $cur = $try;
                }
            }
            $out[] = $cur;
        }

        return $out ?: ['-'];
    }

    private function sub(string $t): void
    {
        $this->need(30);
        $this->p->text(self::M, $this->y, $t, 9.5, true, 'left', self::DK);
        $this->p->line(self::M, $this->y + 4, self::R, $this->y + 4, 0.5, self::LN);
        $this->y += 16;
    }

    private function d(?\Carbon\CarbonInterface $v): ?string
    {
        return $v?->format('j M Y');
    }

    private function yn($v): string
    {
        return $v ? 'Yes' : 'No';
    }

    private function build(?FormSubmission $sub): void
    {
        $e = $this->e;
        $d = $e->details;
        $this->head();

        $this->section('Employment And Contact');
        $this->pairs([['Full Name', $e->name], ['Employee No.', $e->code], ['Department', $e->department?->name], ['Team', $e->team],
            ['Work E-mail', $e->work_email], ['Personal E-mail', $e->personal_email], ['Phone', $e->phone], [$e->id_type === 'passport' ? 'Passport No.' : 'IC No.', $e->id_number]]);

        $this->section('I. Personal Information');
        $this->full('Address', $d?->address);
        $this->pairs([['Nationality', $e->nationality], ['Date Of Birth', $this->d($e->date_of_birth)], ['Marital Status', $d?->marital_status], ['Spouse Working', $this->yn($d?->spouse_works)],
            ['Children', (string) ($d?->children ?? 0)], ['Date Available', $this->d($d?->available_on)], ['Employment', $d?->employment_desired]]);

        $this->section('II. Employment Eligibility');
        $this->pairs([['Work Status', $d?->work_status], ['Permit No.', $d?->permit_no], ['Permit Expiry', $this->d($d?->permit_expires_on)], ['Passport Expiry', $this->d($d?->passport_expires_on)],
            ['Worked Here Before', $this->yn($d?->worked_before)], ['Convicted', $this->yn($d?->convicted)]]);
        if ($d?->convicted) {
            $this->full('Explanation', $d->conviction_explanation);
        }

        $this->section('III. Education');
        $this->full('Highest Qualification', $d?->highest_qualification);
        foreach ($e->education as $i => $x) {
            $this->sub((\App\Livewire\Concerns\InformationFormFields::KINDS[$x->kind] ?? 'Education').' #'.($i + 1));
            $this->pairs([['Name', $x->school], ['City / State', $x->location], ['From', $x->from_month], ['To', $x->to_month], ['Graduated', $this->yn($x->graduated)], ['Certificate', $x->certificate]]);
        }

        $this->section('IV. Previous Employment');
        foreach ($e->previousJobs as $i => $j) {
            $this->sub('Employer #'.($i + 1));
            $this->pairs([['Employer', $j->employer], ['Job Title', $j->title], ['E-mail', $j->email], ['Phone', $j->phone], ['Address', $j->address], ['Period', trim(($j->from_month ?? '').' to '.($j->to_month ?? ''), ' ')],
                ['Starting Pay', $j->start_pay_sen ? 'RM '.number_format($j->start_pay_sen / 100, 2) : null], ['Ending Pay', $j->end_pay_sen ? 'RM '.number_format($j->end_pay_sen / 100, 2) : null]]);
            $this->full('Responsibilities', $j->duties);
            $this->full('Reason Left', $j->reason_left);
        }
        if ($e->previousJobs->isEmpty()) {
            $this->full('', 'None');
        }

        $this->section('V. References');
        foreach ($e->references as $i => $r) {
            $this->sub('Reference #'.($i + 1));
            $this->pairs([['Name', $r->name], ['Relationship', $r->relationship], ['Company', $r->company], ['Title', $r->title], ['E-mail', $r->email], ['Phone', $r->phone]]);
        }
        if ($e->references->isEmpty()) {
            $this->full('', 'None');
        }

        $this->section('VI. Armed Forces Or Police Service');
        $this->pairs([['Served', $this->yn($d?->served)]]);
        if ($d?->served) {
            $this->pairs([['Branch / Unit', $d->service_branch], ['Rank', $d->service_rank], ['From', $d->service_from], ['To', $d->service_to], ['Discharge', $d->service_discharge]]);
            $this->full('Explanation', $d->service_explanation);
        }

        $this->section('VII. Emergency Contact');
        $this->pairs([['Name', $d?->emergency_name], ['Relationship', $d?->emergency_relation], ['Phone', $d?->emergency_phone]]);
        foreach ((array) ($d?->emergency_extra) as $c) {
            $this->pairs([['Name', $c['name'] ?? null], ['Relationship', $c['relation'] ?? null], ['Phone', $c['phone'] ?? null]]);
        }

        $this->section('VIII. Statutory Numbers');
        $this->pairs([['EPF No.', $d?->epf_pending ? 'Not yet registered' : $d?->epf_no], ['Income Tax No.', $d?->tax_pending ? 'Not yet registered' : $d?->tax_no]]);

        $this->section('IX. Bank Account');
        $this->pairs([['Bank', $d?->bank], ['Account Holder', $d?->bank_account_name ?: $e->name], ['Account No.', $d?->bank_account]]);

        $this->need(90);
        $this->y += 10;
        $this->p->text(self::M, $this->y, 'Declaration', 10, true, 'left', self::DK);
        $this->y += 14;
        $this->p->text(self::M, $this->y, 'I confirm that the information above is true and complete, and I will tell HR of any change.', 9, false, 'left', self::GREY);
        $this->y += 20;
        $sub ??= FormLinks::current($e);
        if ($sub && $sub->signed_at) {
            $this->p->text(self::M, $this->y, 'Signed online by '.$sub->signed_name, 10, true, 'left', self::DK);
            $this->y += 14;
            $this->p->text(self::M, $this->y, $sub->signed_at->format('j M Y, H:i').($sub->signed_ip ? '  ·  IP '.$sub->signed_ip : ''), 9, false, 'left', self::GREY);
        } else {
            $this->p->line(self::M, $this->y + 20, self::M + 200, $this->y + 20, 0.8, self::DK);
            $this->p->text(self::M, $this->y + 32, 'Signature and date', 8.5, false, 'left', self::GREY);
        }
        $this->p->text(self::R, 826, 'Generated '.now()->format('j M Y').'  ·  Private & Confidential', 8, false, 'right', self::GREY);
    }
}
