<?php

namespace Database\Seeders;

use App\Models\Claim;
use App\Models\Employee;
use App\Models\PanelVisit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/** Demo claims in every stage and a few panel visits. */
class DemoClaimsSeeder extends Seeder
{
    public function run(): void
    {
        if (Claim::exists()) {
            return;
        }
        $pdf = DemoRecruitmentSeeder::tinyPdf('Demo receipt');
        $emp = fn (string $n) => Employee::where('name', $n)->first();
        $rows = [
            ['Rex', 'Travel & Transport', 4550, -9, 'Taxi to client meeting', 'Pending Manager'],
            ['Wilson Chia', 'Meals & Entertainment', 18800, -6, 'Client lunch', 'Pending Manager'],
            ['Rex', 'Dental & Optical', 25000, -20, 'Dental scaling and filling', 'Pending HR Check'],
            ['Gan Siong Yi', 'Office & Other', 12900, -12, 'Whiteboard and markers', 'Pending HR Check'],
            ['Ellie', 'Travel & Transport', 3200, -8, 'Parking at bank', 'Pending HR Check'],
            ['Leon Ong', 'Meals & Entertainment', 9600, -15, 'Team dinner', 'Awaiting Payment'],
            ['Rex', 'Travel & Transport', 8800, -30, 'Train tickets', 'Paid'],
            ['Wilson Chia', 'Dental & Optical', 40000, -40, 'Glasses', 'Rejected'],
        ];
        foreach ($rows as $i => [$who, $type, $sen, $off, $desc, $status]) {
            $e = $emp($who);
            if (! $e) {
                continue;
            }
            $path = 'receipts/demo'.($i + 1).'.pdf';
            Storage::disk('local')->put($path, $pdf);
            $hr = Employee::where('is_hr', true)->first();
            $c = Claim::create([
                'code' => 'CL-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT), 'employee_id' => $e->id, 'type' => $type, 'amount_sen' => $sen,
                'receipt_on' => today()->addDays($off)->format('Y-m-d'), 'description' => $desc, 'receipt_path' => $path, 'receipt_name' => 'receipt.pdf', 'status' => $status,
            ]);
            if (in_array($status, ['Pending HR Check', 'Awaiting Payment', 'Paid'], true)) {
                $c->update(['manager_by' => $e->manager_id, 'manager_at' => now()->subDays(3)]);
            }
            if (in_array($status, ['Awaiting Payment', 'Paid'], true)) {
                $c->update(['checked_by' => $hr?->id, 'checked_at' => now()->subDays(2), 'approved_sen' => $sen, 'original_received' => $type === Claim::DENTAL]);
            }
            if ($status === 'Paid') {
                $c->update(['paid_by' => $hr?->id, 'paid_at' => now()->subDay(), 'payment_ref' => 'TRX-DEMO-001']);
            }
            if ($status === 'Rejected') {
                $c->update(['rejected_by' => $e->manager_id, 'rejected_at' => now()->subDays(5), 'reject_reason' => 'Receipt is not in your name']);
            }
        }
        $hr = Employee::where('is_hr', true)->first();
        foreach ([['Rex', -25, 'Basic Consultation', 6500], ['Rex', -10, 'Basic Medication', 3800], ['Wilson Chia', -14, 'Basic Consultation', 7000], ['Wilson Chia', -14, 'Vitamins Or Supplements', 4500]] as [$who, $off, $kind, $bill]) {
            $e = $emp($who);
            if (! $e) {
                continue;
            }
            $covered = PanelVisit::KINDS[$kind][0];
            PanelVisit::create(['employee_id' => $e->id, 'visit_on' => today()->addDays($off)->format('Y-m-d'), 'clinic' => 'HealthMetrics Panel Clinic', 'kind' => $kind, 'bill_sen' => $bill,
                'company_pays_sen' => $covered ? $bill : 0, 'employee_pays_sen' => $covered ? 0 : $bill, 'recorded_by' => $hr?->id]);
        }
    }
}
