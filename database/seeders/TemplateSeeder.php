<?php

namespace Database\Seeders;

use App\Models\DocumentTemplate;
use App\Models\Employee;
use App\Support\Audit;
use App\Support\TemplatePdfs;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/** The three starting templates. Safe to run again: existing templates are left alone. Run it once in production too (php artisan db:seed --class=TemplateSeeder). */
class TemplateSeeder extends Seeder
{
    public function run(): void
    {
        $hr = Employee::where('is_hr', true)->first();
        foreach ([
            ['employee-information-form', 'Employee Information Form', 'Blank form for a new hire to fill in and sign', fn () => TemplatePdfs::employeeForm()],
            ['offer-letter', 'Offer Letter', 'Replace the [brackets] before sending', fn () => TemplatePdfs::offerLetter()],
            ['employee-nda', 'Employee NDA', 'Non-disclosure agreement', fn () => TemplatePdfs::nda()],
        ] as [$slug, $name, $desc, $make]) {
            if (DocumentTemplate::where('slug', $slug)->exists()) {
                continue;
            }
            $t = DocumentTemplate::create(['slug' => $slug, 'name' => $name, 'description' => $desc]);
            $path = 'templates/'.$slug.'-v1.pdf';
            Storage::disk('local')->put($path, $make());
            $t->versions()->create(['version' => 1, 'path' => $path, 'file_name' => $slug.'.pdf', 'note' => 'Starting version', 'uploaded_by' => $hr?->id]);
        }
    }
}
