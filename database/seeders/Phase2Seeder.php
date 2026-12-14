<?php

namespace Database\Seeders;

use App\Models\BenefitPlan;
use App\Models\DocumentTemplate;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\GeoFence;
use App\Models\HrDocument;
use App\Models\Location;
use App\Models\OnboardingTemplate;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SalaryReviewCycle;
use App\Models\SalaryStructure;
use App\Models\Shift;
use App\Models\SignatureRequest;
use Illuminate\Database\Seeder;

class Phase2Seeder extends Seeder
{
    public function run(): void
    {
        // Add payroll.manage permission and attach to Super Admin & HR Admin
        $payrollPerm = Permission::firstOrCreate(
            ['slug' => 'payroll.manage'],
            ['module' => 'payroll', 'action' => 'manage', 'description' => 'Manage salary structures, payroll runs, and compensation']
        );
        foreach (['super_admin', 'hr_admin'] as $slug) {
            if ($role = Role::where('slug', $slug)->first()) {
                $role->permissions()->syncWithoutDetaching([$payrollPerm->id]);
            }
        }

        $pp = Location::where('code', 'KH-PP')->first();

        // Geo-Fence for Phnom Penh HQ
        GeoFence::firstOrCreate(['name' => 'Phnom Penh HQ Office'], [
            'location_id' => $pp?->id,
            'latitude' => 11.5564,
            'longitude' => 104.9282,
            'radius_meters' => 500,
        ]);

        // Shifts
        Shift::firstOrCreate(['code' => 'DAY-09'], [
            'name_en' => 'Standard Day Shift (09:00–18:00)',
            'name_km' => 'វេនការងារពេលថ្ងៃ (០៩:០០–១៨:០០)',
            'start_time' => '09:00:00',
            'end_time' => '18:00:00',
            'break_minutes' => 60,
            'grace_minutes' => 15,
        ]);
        Shift::firstOrCreate(['code' => 'EARLY-08'], [
            'name_en' => 'Early Shift (08:00–17:00)',
            'name_km' => 'វេនការងារព្រឹក (០៨:០០–១៧:០០)',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'break_minutes' => 60,
            'grace_minutes' => 15,
        ]);

        // Onboarding Template
        OnboardingTemplate::firstOrCreate(['name_en' => 'Standard Employee Onboarding'], [
            'name_km' => 'ដំណើរការទទួលបុគ្គលិកថ្មីស្តង់ដារ',
            'default_tasks' => [
                ['title_en' => 'Collect signed employment contract & national ID', 'title_km' => 'ប្រមូលកិច្ចសន្យាការងារ និងអត្តសញ្ញាណប័ណ្ណ', 'assigned_role' => 'hr', 'category' => 'document'],
                ['title_en' => 'Provision laptop, corporate email & VPN', 'title_km' => 'រៀបចំកុំព្យូទ័រ អ៊ីមែលក្រុមហ៊ុន និង VPN', 'assigned_role' => 'it', 'category' => 'provisioning'],
                ['title_en' => 'Team introduction & 30-60-90 day plan', 'title_km' => 'ណែនាំក្រុមការងារ និងផែនការ ៣០-៦០-៩០ ថ្ងៃ', 'assigned_role' => 'manager', 'category' => 'checklist'],
                ['title_en' => 'Complete welcome orientation & policy review', 'title_km' => 'បញ្ចប់វគ្គណែនាំស្វាគមន៍ និងអានគោលការណ៍', 'assigned_role' => 'new_hire', 'category' => 'training'],
            ],
        ]);

        // Document Template & Sample Document with Signature Request
        DocumentTemplate::firstOrCreate(['code' => 'EMP-CONTRACT-KH'], [
            'title_en' => 'Cambodia Standard Employment Contract',
            'title_km' => 'កិច្ចសន្យាការងារស្តង់ដារកម្ពុជា',
            'category' => 'contract',
            'body_en' => 'This Employment Agreement is entered into between the Company and {{employee_name}} effective {{hire_date}}.',
            'body_km' => 'កិច្ចសន្យាការងារនេះត្រូវបានធ្វើឡើងរវាងក្រុមហ៊ុន និង {{employee_name}} ចាប់ពីថ្ងៃទី {{hire_date}}។',
        ]);

        $staff = Employee::where('employee_code', 'EMP-004')->first();
        if ($staff) {
            $doc = HrDocument::firstOrCreate(['title_en' => 'Annual Confidentiality & NDA Agreement'], [
                'title_km' => 'កិច្ចព្រមព្រៀងរក្សាការសម្ងាត់ប្រចាំឆ្នាំ (NDA)',
                'category' => 'compliance',
                'employee_id' => $staff->id,
                'access_level' => 'employee_private',
                'expiry_date' => now()->addMonths(11)->toDateString(),
                'requires_signature' => true,
            ]);
            SignatureRequest::firstOrCreate(['hr_document_id' => $doc->id, 'employee_id' => $staff->id], [
                'status' => 'pending',
            ]);
        }

        // Salary Structures & Employee Salaries
        $structEng = SalaryStructure::firstOrCreate(['code' => 'SAL-ENG'], [
            'name_en' => 'Engineering Salary Band',
            'name_km' => 'រចនាសម្ព័ន្ធប្រាក់បៀវត្សផ្នែកវិស្វកម្ម',
            'currency' => 'USD',
            'base_salary' => 1800,
            'allowances' => [['name' => 'Transport & Meal', 'amount' => 150]],
            'deductions' => [],
            'tax_rate_percent' => 10,
            'nssf_rate_percent' => 2,
        ]);

        $salaries = [
            'EMP-001' => 3500,
            'EMP-002' => 2200,
            'EMP-003' => 2500,
            'EMP-004' => 1500,
        ];
        foreach ($salaries as $code => $base) {
            if ($emp = Employee::where('employee_code', $code)->first()) {
                EmployeeSalary::firstOrCreate(['employee_id' => $emp->id], [
                    'salary_structure_id' => $structEng->id,
                    'base_salary' => $base,
                    'monthly_allowances' => 150,
                    'monthly_deductions' => 0,
                    'currency' => 'USD',
                    'bank_name' => 'ABA Bank',
                    'effective_date' => now()->startOfYear()->toDateString(),
                ]);
            }
        }

        // Salary Review Cycle
        SalaryReviewCycle::firstOrCreate(['year' => (int) now()->year], [
            'name_en' => now()->year.' Annual Merit Review',
            'name_km' => 'ការពិនិត្យដំឡើងប្រាក់បៀវត្សប្រចាំឆ្នាំ '.now()->year,
            'budget_percent' => 6.00,
            'status' => 'open',
        ]);

        // Benefit Plans
        BenefitPlan::firstOrCreate(['code' => 'BEN-HEALTH'], [
            'name_en' => 'Forte Comprehensive Health Insurance',
            'name_km' => 'ធានារ៉ាប់រងសុខភាពទូលំទូលាយ Forte',
            'category' => 'health_insurance',
            'provider' => 'Forte Insurance Cambodia',
            'employer_contribution' => 65,
            'employee_contribution' => 15,
            'currency' => 'USD',
        ]);
        BenefitPlan::firstOrCreate(['code' => 'BEN-PENSION'], [
            'name_en' => 'NSSF & Voluntary Retirement Savings',
            'name_km' => 'មូលនិធិសោធននិវត្តន៍ ប.ស.ស និងសន្សំស្ម័គ្រចិត្ត',
            'category' => 'retirement',
            'provider' => 'NSSF Cambodia',
            'employer_contribution' => 40,
            'employee_contribution' => 40,
            'currency' => 'USD',
        ]);
    }
}
