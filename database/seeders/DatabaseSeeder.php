<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\CostCenter;
use App\Models\CustomFieldDefinition;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmploymentHistory;
use App\Models\HelpdeskTicket;
use App\Models\HrPolicy;
use App\Models\KnowledgeBaseArticle;
use App\Models\LeaveBalance;
use App\Models\LeavePolicy;
use App\Models\LeaveType;
use App\Models\Location;
use App\Models\Permission;
use App\Models\PublicHoliday;
use App\Models\Role;
use App\Models\SsoProvider;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Permissions
        $permissionDefs = [
            ['rbac', 'view', 'View roles, permissions, and user assignments'],
            ['rbac', 'manage', 'Create and modify roles, permissions, and SSO'],
            ['organization', 'view', 'View organization structure and org chart'],
            ['organization', 'manage', 'Manage locations, cost centers, departments, teams'],
            ['employees', 'view', 'View employee directory and profiles'],
            ['employees', 'manage', 'Create, update, import, and manage employees'],
            ['audit', 'view', 'View system audit logs'],
            ['leave', 'view', 'View leave requests and balances'],
            ['leave', 'manage', 'Configure leave types, policies, holidays, and accruals'],
            ['leave', 'approve', 'Approve or reject team leave requests'],
            ['leave', 'approve_hr', 'Final HR approval for leave requests'],
            ['ess', 'manage', 'Manage announcements, HR policies, and helpdesk tickets'],
        ];

        $permissions = [];
        foreach ($permissionDefs as [$module, $action, $desc]) {
            $slug = "{$module}.{$action}";
            $permissions[$slug] = Permission::firstOrCreate(
                ['slug' => $slug],
                ['module' => $module, 'action' => $action, 'description' => $desc]
            );
        }

        // 2. Roles
        $superAdmin = Role::firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin', 'description' => 'Full platform administrator', 'is_system' => true]);
        $hrAdmin = Role::firstOrCreate(['slug' => 'hr_admin'], ['name' => 'HR Admin', 'description' => 'HR operations and employee records', 'is_system' => true]);
        $managerRole = Role::firstOrCreate(['slug' => 'manager'], ['name' => 'Manager', 'description' => 'Department or team manager', 'is_system' => true]);
        $employeeRole = Role::firstOrCreate(['slug' => 'employee'], ['name' => 'Employee', 'description' => 'Standard employee self-service access', 'is_system' => true]);

        $superAdmin->permissions()->sync(collect($permissions)->pluck('id'));
        $hrAdmin->permissions()->sync(collect($permissions)->except(['rbac.manage'])->pluck('id'));
        $managerRole->permissions()->sync([
            $permissions['organization.view']->id,
            $permissions['employees.view']->id,
            $permissions['leave.view']->id,
            $permissions['leave.approve']->id,
        ]);
        $employeeRole->permissions()->sync([
            $permissions['organization.view']->id,
            $permissions['leave.view']->id,
        ]);

        // 3. SSO Providers (ready to configure)
        SsoProvider::firstOrCreate(['driver' => 'google'], [
            'name' => 'Google Workspace SSO',
            'discovery_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'redirect_uri' => 'http://localhost:3000/auth/sso/google',
            'enabled' => true,
        ]);
        SsoProvider::firstOrCreate(['driver' => 'microsoft'], [
            'name' => 'Microsoft Entra ID (OIDC)',
            'discovery_url' => 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize',
            'redirect_uri' => 'http://localhost:3000/auth/sso/microsoft',
            'enabled' => true,
        ]);

        // 4. Locations & Cost Centers
        $pp = Location::firstOrCreate(['code' => 'KH-PP'], [
            'name' => 'Phnom Penh HQ',
            'country' => 'Cambodia',
            'city' => 'Phnom Penh',
            'address' => 'Preah Norodom Blvd, Daun Penh',
            'timezone' => 'Asia/Phnom_Penh',
            'currency' => 'USD',
        ]);
        $sr = Location::firstOrCreate(['code' => 'KH-SR'], [
            'name' => 'Siem Reap Branch',
            'country' => 'Cambodia',
            'city' => 'Siem Reap',
            'address' => 'Sivutha Blvd, Svay Dangkum',
            'timezone' => 'Asia/Phnom_Penh',
            'currency' => 'USD',
        ]);

        $ccEng = CostCenter::firstOrCreate(['code' => 'CC-100'], ['name' => 'Engineering & Product', 'annual_budget' => 450000, 'currency' => 'USD']);
        $ccHr = CostCenter::firstOrCreate(['code' => 'CC-200'], ['name' => 'People & Operations', 'annual_budget' => 180000, 'currency' => 'USD']);

        // 5. Default Users
        $adminUser = User::firstOrCreate(
            ['email' => 'admin@hrm.local'],
            ['name' => 'Vibol Sen', 'password' => 'password123', 'locale' => 'en', 'timezone' => 'Asia/Phnom_Penh', 'currency' => 'USD']
        );
        $adminUser->roles()->syncWithoutDetaching([$superAdmin->id]);

        $hrUser = User::firstOrCreate(
            ['email' => 'hr@hrm.local'],
            ['name' => 'Sophea Chan', 'password' => 'password123', 'locale' => 'km', 'timezone' => 'Asia/Phnom_Penh', 'currency' => 'USD']
        );
        $hrUser->roles()->syncWithoutDetaching([$hrAdmin->id]);

        $mgrUser = User::firstOrCreate(
            ['email' => 'manager@hrm.local'],
            ['name' => 'Dara Sok', 'password' => 'password123', 'locale' => 'en', 'timezone' => 'Asia/Phnom_Penh', 'currency' => 'USD']
        );
        $mgrUser->roles()->syncWithoutDetaching([$managerRole->id]);

        $empUser = User::firstOrCreate(
            ['email' => 'employee@hrm.local'],
            ['name' => 'Bopha Meas', 'password' => 'password123', 'locale' => 'km', 'timezone' => 'Asia/Phnom_Penh', 'currency' => 'USD']
        );
        $empUser->roles()->syncWithoutDetaching([$employeeRole->id]);

        // 6. Departments & Teams
        $deptEng = Department::firstOrCreate(['code' => 'ENG'], [
            'name' => 'Engineering',
            'description' => 'Software engineering and platform architecture',
            'location_id' => $pp->id,
            'cost_center_id' => $ccEng->id,
            'head_user_id' => $mgrUser->id,
        ]);
        $deptHr = Department::firstOrCreate(['code' => 'HR'], [
            'name' => 'Human Resources',
            'description' => 'People operations, talent, and compliance',
            'location_id' => $pp->id,
            'cost_center_id' => $ccHr->id,
            'head_user_id' => $hrUser->id,
        ]);

        $teamPlatform = Team::firstOrCreate(['code' => 'ENG-PLAT'], [
            'name' => 'Platform & Core Systems',
            'department_id' => $deptEng->id,
            'lead_user_id' => $mgrUser->id,
        ]);
        $teamPeople = Team::firstOrCreate(['code' => 'HR-OPS'], [
            'name' => 'People Operations',
            'department_id' => $deptHr->id,
            'lead_user_id' => $hrUser->id,
        ]);

        // 7. Employees
        $empAdmin = Employee::firstOrCreate(['employee_code' => 'EMP-001'], [
            'user_id' => $adminUser->id,
            'first_name' => 'Vibol',
            'last_name' => 'Sen',
            'khmer_name' => 'សែន វិបុល',
            'email' => 'admin@hrm.local',
            'phone' => '+855 12 100 001',
            'date_of_birth' => '1994-12-18',
            'gender' => 'male',
            'nationality' => 'Cambodian',
            'job_title' => 'Managing Director',
            'grade' => 'G10',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'hire_date' => '2022-01-10',
            'department_id' => $deptEng->id,
            'location_id' => $pp->id,
            'cost_center_id' => $ccEng->id,
        ]);

        $empHr = Employee::firstOrCreate(['employee_code' => 'EMP-002'], [
            'user_id' => $hrUser->id,
            'first_name' => 'Sophea',
            'last_name' => 'Chan',
            'khmer_name' => 'ចាន់ សុភា',
            'email' => 'hr@hrm.local',
            'phone' => '+855 12 100 002',
            'date_of_birth' => '1995-05-12',
            'gender' => 'female',
            'nationality' => 'Cambodian',
            'job_title' => 'HR Manager',
            'grade' => 'G8',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'hire_date' => '2023-12-01',
            'department_id' => $deptHr->id,
            'team_id' => $teamPeople->id,
            'location_id' => $pp->id,
            'cost_center_id' => $ccHr->id,
            'manager_id' => $empAdmin->id,
        ]);

        $empMgr = Employee::firstOrCreate(['employee_code' => 'EMP-003'], [
            'user_id' => $mgrUser->id,
            'first_name' => 'Dara',
            'last_name' => 'Sok',
            'khmer_name' => 'សុខ តារា',
            'email' => 'manager@hrm.local',
            'phone' => '+855 12 100 003',
            'date_of_birth' => '1992-08-22',
            'gender' => 'male',
            'nationality' => 'Cambodian',
            'job_title' => 'Engineering Lead',
            'grade' => 'G8',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'hire_date' => '2023-03-15',
            'department_id' => $deptEng->id,
            'team_id' => $teamPlatform->id,
            'location_id' => $pp->id,
            'cost_center_id' => $ccEng->id,
            'manager_id' => $empAdmin->id,
        ]);

        $empStaff = Employee::firstOrCreate(['employee_code' => 'EMP-004'], [
            'user_id' => $empUser->id,
            'first_name' => 'Bopha',
            'last_name' => 'Meas',
            'khmer_name' => 'មាស បុប្ផា',
            'email' => 'employee@hrm.local',
            'phone' => '+855 12 100 004',
            'date_of_birth' => '1998-12-25',
            'gender' => 'female',
            'nationality' => 'Cambodian',
            'job_title' => 'Software Engineer',
            'grade' => 'G5',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'hire_date' => '2024-06-01',
            'department_id' => $deptEng->id,
            'team_id' => $teamPlatform->id,
            'location_id' => $sr->id,
            'cost_center_id' => $ccEng->id,
            'manager_id' => $empMgr->id,
        ]);

        foreach ([$empAdmin, $empHr, $empMgr, $empStaff] as $emp) {
            EmploymentHistory::firstOrCreate([
                'employee_id' => $emp->id,
                'change_type' => 'hire',
            ], [
                'job_title' => $emp->job_title,
                'grade' => $emp->grade,
                'department_id' => $emp->department_id,
                'location_id' => $emp->location_id,
                'effective_date' => $emp->hire_date,
                'notes' => 'Initial hire record',
                'recorded_by' => $adminUser->id,
            ]);
        }

        // 8. Custom Fields
        CustomFieldDefinition::firstOrCreate(['field_key' => 'nssf_number'], [
            'label_en' => 'NSSF ID Number',
            'label_km' => 'លេខប័ណ្ណ ប.ស.ស',
            'field_type' => 'text',
            'sort_order' => 1,
        ]);
        CustomFieldDefinition::firstOrCreate(['field_key' => 'tshirt_size'], [
            'label_en' => 'Uniform / T-Shirt Size',
            'label_km' => 'ទំហំអាវឯកសណ្ឋាន',
            'field_type' => 'select',
            'options' => ['S', 'M', 'L', 'XL', 'XXL'],
            'sort_order' => 2,
        ]);

        // 9. Leave Types, Policies, Holidays & Balances
        $al = LeaveType::firstOrCreate(['code' => 'AL'], ['name_en' => 'Annual Leave', 'name_km' => 'ច្បាប់ឈប់សម្រាកប្រចាំឆ្នាំ', 'is_paid' => true, 'default_days_per_year' => 18, 'max_carry_forward' => 6, 'color' => '#2563eb']);
        $sl = LeaveType::firstOrCreate(['code' => 'SL'], ['name_en' => 'Sick Leave', 'name_km' => 'ច្បាប់ឈប់សម្រាកដោយជំងឺ', 'is_paid' => true, 'requires_attachment' => true, 'default_days_per_year' => 12, 'max_carry_forward' => 0, 'color' => '#dc2626']);
        $ml = LeaveType::firstOrCreate(['code' => 'ML'], ['name_en' => 'Maternity Leave', 'name_km' => 'ច្បាប់សម្រាកមាតុភាព', 'is_paid' => true, 'default_days_per_year' => 90, 'max_carry_forward' => 0, 'color' => '#9333ea']);
        $ul = LeaveType::firstOrCreate(['code' => 'UL'], ['name_en' => 'Unpaid Leave', 'name_km' => 'ច្បាប់ឈប់សម្រាកគ្មានប្រាក់ឈ្នួល', 'is_paid' => false, 'default_days_per_year' => 30, 'max_carry_forward' => 0, 'color' => '#64748b']);

        LeavePolicy::firstOrCreate(['name' => 'Cambodia Full-Time Annual Leave'], [
            'leave_type_id' => $al->id,
            'location_id' => $pp->id,
            'employment_type' => 'full_time',
            'annual_entitlement' => 18,
            'accrual_frequency' => 'monthly',
            'carry_forward_limit' => 6,
        ]);

        $year = (int) now()->year;
        PublicHoliday::firstOrCreate(['holiday_date' => "{$year}-01-01"], ['name_en' => 'International New Year Day', 'name_km' => 'ទិវាចូលឆ្នាំសកល', 'is_recurring' => true]);
        PublicHoliday::firstOrCreate(['holiday_date' => "{$year}-04-14"], ['name_en' => 'Khmer New Year', 'name_km' => 'ពិធីបុណ្យចូលឆ្នាំថ្មីប្រពៃណីជាតិ', 'is_recurring' => true]);
        PublicHoliday::firstOrCreate(['holiday_date' => "{$year}-11-09"], ['name_en' => 'Independence Day', 'name_km' => 'ទិវាបុណ្យឯករាជ្យជាតិ', 'is_recurring' => true]);
        PublicHoliday::firstOrCreate(['holiday_date' => ($year + 1).'-01-01'], ['name_en' => 'International New Year Day', 'name_km' => 'ទិវាចូលឆ្នាំសកល', 'is_recurring' => true]);

        foreach ([$empAdmin, $empHr, $empMgr, $empStaff] as $emp) {
            foreach ([$al, $sl, $ul] as $lt) {
                LeaveBalance::firstOrCreate(
                    ['employee_id' => $emp->id, 'leave_type_id' => $lt->id, 'year' => $year],
                    ['entitled_days' => $lt->default_days_per_year, 'accrued_days' => $lt->default_days_per_year]
                );
            }
        }

        // 10. ESS Bilingual Announcements, HR Policies, KB & Sample Ticket
        Announcement::firstOrCreate(['title_en' => 'Welcome to the New HRM System'], [
            'title_km' => 'សូមស្វាគមន៍មកកាន់ប្រព័ន្ធគ្រប់គ្រងធនធានមនុស្សថ្មី',
            'body_en' => 'You can now manage your profile, submit leave requests, read company policies, and contact HR Help Desk in both English and Khmer.',
            'body_km' => 'ឥឡូវនេះអ្នកអាចគ្រប់គ្រងព័ត៌មានផ្ទាល់ខ្លួន ស្នើសុំច្បាប់ឈប់សម្រាក អានគោលការណ៍ក្រុមហ៊ុន និងទាក់ទងផ្នែកជំនួយធនធានមនុស្សជាភាសាអង់គ្លេស និងខ្មែរ។',
            'category' => 'general',
            'is_pinned' => true,
            'published_by' => $hrUser->id,
            'published_at' => now(),
        ]);

        HrPolicy::firstOrCreate(['title_en' => 'Employee Code of Conduct & Leave Policy'], [
            'title_km' => 'ក្រមសីលធម៌បុគ្គលិក និងគោលការណ៍ឈប់សម្រាក',
            'category' => 'compliance',
            'version' => '2.0',
            'content_en' => 'All full-time employees accrue 1.5 days of paid annual leave per month (18 days per year) in accordance with Cambodian Labor Law.',
            'content_km' => 'បុគ្គលិកពេញម៉ោងទាំងអស់ទទួលបានច្បាប់ឈប់សម្រាកប្រចាំឆ្នាំមានប្រាក់ឈ្នួល ១.៥ ថ្ងៃក្នុងមួយខែ (១៨ ថ្ងៃក្នុងមួយឆ្នាំ) ស្របតាមច្បាប់ការងារកម្ពុជា។',
            'requires_acknowledgment' => true,
        ]);

        KnowledgeBaseArticle::firstOrCreate(['slug' => 'how-to-request-annual-leave'], [
            'category' => 'leave',
            'title_en' => 'How to submit an annual leave request',
            'title_km' => 'របៀបដាក់សំណើសុំច្បាប់ឈប់សម្រាកប្រចាំឆ្នាំ',
            'content_en' => 'Open Leave Management, select Annual Leave, choose your dates, and submit for your manager and HR approval.',
            'content_km' => 'ចូលទៅកាន់ផ្នែកគ្រប់គ្រងច្បាប់ឈប់សម្រាក ជ្រើសរើសច្បាប់ប្រចាំឆ្នាំ កំណត់កាលបរិច្ឆេទ ហើយដាក់ស្នើដើម្បីទទួលបានការអនុម័ត។',
        ]);

        HelpdeskTicket::firstOrCreate(['ticket_number' => 'HR-DEMO01'], [
            'employee_id' => $empStaff->id,
            'category' => 'benefits',
            'priority' => 'medium',
            'subject' => 'NSSF Card Renewal Inquiry',
            'description' => 'Could HR confirm the required documents for updating my NSSF card?',
            'status' => 'open',
        ]);

        $this->call(Phase2Seeder::class);
        $this->call(Phase3Seeder::class);
        $this->call(Phase4Seeder::class);
    }
}
