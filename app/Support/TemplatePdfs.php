<?php

namespace App\Support;

/** The starting versions of the company templates, drawn as one-page PDFs. HR can replace them with their own files. */
class TemplatePdfs
{
    private static function frame(string $title, string $sub): SimplePdf
    {
        $p = new SimplePdf;
        $p->box(0, 0, SimplePdf::W, 70, [27, 42, 107]);
        $p->text(40, 32, 'LN Worldwide Resources', 15, true, 'left', [255, 255, 255])->text(40, 52, $sub, 9.5, false, 'left', [200, 210, 255]);
        $p->text(555, 42, $title, 14, true, 'right', [255, 255, 255]);

        return $p;
    }

    private static function blank(SimplePdf $p, float $x, float $y, float $w, string $label): void
    {
        $p->text($x, $y, $label, 8.5, false, 'left', [110, 118, 140])->line($x, $y + 6, $x + $w, $y + 6);
    }

    public static function employeeForm(): string
    {
        $p = self::frame('Employee Information Form', 'Please complete in capital letters and sign at the end');
        $y = 98;
        $sections = [
            'I. Personal information' => [['Full name', 'IC / passport no.'], ['Date of birth', 'Nationality'], ['Address', 'Phone'], ['Work e-mail', 'Personal e-mail'], ['Marital status', 'Spouse working? / children']],
            'II. Education' => [['Qualification', 'Institution / year']],
            'III. Previous employment' => [['Employer, position, dates (most recent)', 'Reason for leaving']],
            'IV. References' => [['Name, relationship, phone', 'Name, relationship, phone']],
            'V. Emergency contact' => [['Name', 'Relationship / phone']],
            'VI. Statutory numbers and bank' => [['EPF no. (or not yet registered)', 'Income tax no. (or not yet registered)'], ['Bank', 'Account number']],
        ];
        foreach ($sections as $head => $rows) {
            $p->text(40, $y, $head, 10.5, true, 'left', [27, 42, 107]);
            $y += 20;
            foreach ($rows as [$a, $b]) {
                self::blank($p, 40, $y, 235, $a);
                self::blank($p, 310, $y, 245, $b);
                $y += 32;
            }
            $y += 8;
        }
        $p->text(40, $y, 'VII. Declaration', 10.5, true, 'left', [27, 42, 107]);
        $p->text(40, $y + 18, 'I confirm that the information above is true and complete. I will tell HR of any change.', 9);
        self::blank($p, 40, $y + 58, 235, 'Signature');
        self::blank($p, 310, $y + 58, 245, 'Date');
        $p->text(40, 806, 'Return the signed form to HR by your start date. Keep a copy for yourself.', 8.5, false, 'left', [110, 118, 140]);

        return $p->output();
    }

    public static function offerLetter(): string
    {
        $p = self::frame('Offer Letter', 'Template: replace the [brackets] before sending');
        $lines = ['[Date]', '', 'Dear [Candidate name],', '', 'We are pleased to offer you the position of [Position] in the [Department] department of LN Worldwide Resources,', 'starting on [Start date].', '',
            'Monthly salary: RM [Amount]', 'Probation: [Months] months from the start date', 'Reporting to: [Manager]', '', 'Please sign and return a copy of this letter, together with the completed Employee Information Form,',
            'by [Return date]. This offer is subject to the company policies in force.', '', 'Yours sincerely,', '', '[Name]', '[Position]', 'LN Worldwide Resources'];
        foreach ($lines as $i => $l) {
            $p->text(40, 110 + $i * 18, $l, 10);
        }
        self::blank($p, 40, 520, 235, 'Candidate signature');
        self::blank($p, 310, 520, 245, 'Date');

        return $p->output();
    }

    public static function nda(): string
    {
        $p = self::frame('Employee Non-Disclosure Agreement', 'Template');
        $lines = ['This agreement is between LN Worldwide Resources ("the Company") and [Employee name] ("the Employee").', '',
            '1. The Employee will keep confidential all non-public information about the Company, its customers, its people', '    and its systems, during employment and after it ends.', '',
            '2. The Employee will use such information only for the Company\'s work and will return all materials on leaving.', '',
            '3. Personal data of colleagues and customers is handled only as the work needs and the law allows.', '',
            '4. A breach may lead to disciplinary action and legal remedies.'];
        foreach ($lines as $i => $l) {
            $p->text(40, 110 + $i * 18, $l, 10);
        }
        self::blank($p, 40, 400, 235, 'Employee signature');
        self::blank($p, 310, 400, 245, 'Date');

        return $p->output();
    }
}
