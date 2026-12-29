<?php

use App\Http\Controllers\Api\V1\AnalyticsAiController;
use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ChatController;
use App\Http\Controllers\Api\V1\ComplianceWorkflowController;
use App\Http\Controllers\Api\V1\ContractLoanController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\EmployeeController;
use App\Http\Controllers\Api\V1\EngagementController;
use App\Http\Controllers\Api\V1\EnterpriseController;
use App\Http\Controllers\Api\V1\HrExtrasController;
use App\Http\Controllers\Api\V1\EssController;
use App\Http\Controllers\Api\V1\IntegrationMcpController;
use App\Http\Controllers\Api\V1\LearningController;
use App\Http\Controllers\Api\V1\LeaveController;
use App\Http\Controllers\Api\V1\ManagerController;
use App\Http\Controllers\Api\V1\OnboardingController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\PayrollController;
use App\Http\Controllers\Api\V1\PerformanceController;
use App\Http\Controllers\Api\V1\RbacController;
use App\Http\Controllers\Api\V1\RecruitmentController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/health', function () {
    $dbOk = false;
    $minioOk = false;

    try {
        DB::connection()->getPdo();
        $dbOk = true;
    } catch (\Throwable) {
        $dbOk = false;
    }

    try {
        Storage::disk('minio')->exists('.healthcheck');
        $minioOk = true;
    } catch (\Throwable) {
        $minioOk = false;
    }

    $healthy = $dbOk && $minioOk;

    return response()->json([
        'status' => $healthy ? 'ok' : 'degraded',
        'app' => config('app.name'),
        'locale' => app()->getLocale(),
        'services' => [
            'database' => $dbOk ? 'connected' : 'error',
            'minio' => $minioOk ? 'connected' : 'error',
        ],
    ], $healthy ? 200 : 503);
});

Route::prefix('v1')->group(function () {
    // Public Auth, SSO & Public Career Portal
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:10,1');
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');
    Route::get('/auth/sso/providers', [AuthController::class, 'ssoProviders']);
    Route::get('/auth/sso/{driver}/authorize', [AuthController::class, 'ssoAuthorize']);
    Route::get('/auth/avatar/{user}', [AuthController::class, 'showAvatar']);
    Route::get('/company/logo', [EnterpriseController::class, 'showCompanyLogo']);
    Route::get('/careers', [RecruitmentController::class, 'publicCareers']);
    Route::post('/careers/apply', [RecruitmentController::class, 'publicApply'])->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function () {
        // Auth, Profile CRUD, Avatar (MinIO), Preferences (en/km locale), Password, Sessions & MFA
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::put('/auth/profile', [AuthController::class, 'updateProfile']);
        Route::post('/auth/profile/avatar', [AuthController::class, 'uploadAvatar']);
        Route::delete('/auth/profile/avatar', [AuthController::class, 'deleteAvatar']);
        Route::post('/auth/profile/contacts', [AuthController::class, 'storeProfileContact']);
        Route::delete('/auth/profile/contacts/{contact}', [AuthController::class, 'destroyProfileContact']);
        Route::post('/auth/password', [AuthController::class, 'changePassword'])->middleware('throttle:10,1');
        Route::get('/auth/sessions', [AuthController::class, 'sessions']);
        Route::delete('/auth/sessions/{tokenId}', [AuthController::class, 'revokeSession']);
        Route::patch('/auth/preferences', [AuthController::class, 'updatePreferences']);
        Route::post('/auth/mfa/setup', [AuthController::class, 'setupMfa']);
        Route::post('/auth/mfa/enable', [AuthController::class, 'enableMfa'])->middleware('throttle:10,1');
        Route::post('/auth/mfa/disable', [AuthController::class, 'disableMfa'])->middleware('throttle:10,1');

        // RBAC & SSO Admin
        Route::prefix('rbac')->group(function () {
            Route::get('/roles', [RbacController::class, 'roles'])->middleware('permission:rbac.view');
            Route::post('/roles', [RbacController::class, 'storeRole'])->middleware('permission:rbac.manage');
            Route::put('/roles/{role}', [RbacController::class, 'updateRole'])->middleware('permission:rbac.manage');
            Route::delete('/roles/{role}', [RbacController::class, 'destroyRole'])->middleware('permission:rbac.manage');
            Route::get('/permissions', [RbacController::class, 'permissions'])->middleware('permission:rbac.view');
            Route::get('/users', [RbacController::class, 'users'])->middleware('permission:rbac.view');
            Route::post('/users', [RbacController::class, 'storeUser'])->middleware('permission:rbac.manage');
            Route::put('/users/{user}', [RbacController::class, 'updateUser'])->middleware('permission:rbac.manage');
            Route::delete('/users/{user}', [RbacController::class, 'destroyUser'])->middleware('permission:rbac.manage');
            Route::put('/users/{user}/roles', [RbacController::class, 'assignUserRoles'])->middleware('permission:rbac.manage');
            Route::post('/users/{user}/reset-password', [RbacController::class, 'resetUserPassword'])->middleware('permission:rbac.manage');
            Route::post('/users/{user}/reset-mfa', [RbacController::class, 'resetUserMfa'])->middleware('permission:rbac.manage');
            Route::post('/users/{user}/revoke-sessions', [RbacController::class, 'revokeUserSessions'])->middleware('permission:rbac.manage');
            Route::get('/sso-providers', [RbacController::class, 'listSsoProviders'])->middleware('permission:rbac.view');
            Route::post('/sso-providers', [RbacController::class, 'upsertSsoProvider'])->middleware('permission:rbac.manage');
        });

        // Organization Structure
        Route::prefix('organization')->group(function () {
            Route::get('/org-chart', [OrganizationController::class, 'orgChart']);

            Route::get('/locations', [OrganizationController::class, 'locations']);
            Route::post('/locations', [OrganizationController::class, 'storeLocation'])->middleware('permission:organization.manage');
            Route::put('/locations/{location}', [OrganizationController::class, 'updateLocation'])->middleware('permission:organization.manage');
            Route::delete('/locations/{location}', [OrganizationController::class, 'destroyLocation'])->middleware('permission:organization.manage');

            Route::get('/cost-centers', [OrganizationController::class, 'costCenters']);
            Route::post('/cost-centers', [OrganizationController::class, 'storeCostCenter'])->middleware('permission:organization.manage');
            Route::put('/cost-centers/{costCenter}', [OrganizationController::class, 'updateCostCenter'])->middleware('permission:organization.manage');
            Route::delete('/cost-centers/{costCenter}', [OrganizationController::class, 'destroyCostCenter'])->middleware('permission:organization.manage');

            Route::get('/departments', [OrganizationController::class, 'departments']);
            Route::post('/departments', [OrganizationController::class, 'storeDepartment'])->middleware('permission:organization.manage');
            Route::put('/departments/{department}', [OrganizationController::class, 'updateDepartment'])->middleware('permission:organization.manage');
            Route::delete('/departments/{department}', [OrganizationController::class, 'destroyDepartment'])->middleware('permission:organization.manage');

            Route::get('/teams', [OrganizationController::class, 'teams']);
            Route::post('/teams', [OrganizationController::class, 'storeTeam'])->middleware('permission:organization.manage');
            Route::put('/teams/{team}', [OrganizationController::class, 'updateTeam'])->middleware('permission:organization.manage');
            Route::delete('/teams/{team}', [OrganizationController::class, 'destroyTeam'])->middleware('permission:organization.manage');
        });

        // Role-Based Executive Dashboards (Task 43)
        Route::get('/dashboard/summary', [DashboardController::class, 'summary']);

        // Core HR Employees, Custom Fields, Bulk Import/Export
        Route::get('/employees/export', [EmployeeController::class, 'exportCsv'])->middleware('permission:employees.view');
        Route::post('/employees/import', [EmployeeController::class, 'bulkImport'])->middleware('permission:employees.manage');
        Route::get('/custom-fields', [EmployeeController::class, 'customFields']);
        Route::post('/custom-fields', [EmployeeController::class, 'storeCustomField'])->middleware('permission:employees.manage');
        Route::delete('/custom-fields/{customField}', [EmployeeController::class, 'destroyCustomField'])->middleware('permission:employees.manage');

        Route::get('/employees', [EmployeeController::class, 'index'])->middleware('permission:employees.view');
        Route::post('/employees', [EmployeeController::class, 'store'])->middleware('permission:employees.manage');
        Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->middleware('permission:employees.view');
        Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->middleware('permission:employees.manage');
        Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])->middleware('permission:employees.manage');
        Route::post('/employees/{employee}/contacts', [EmployeeController::class, 'addContact'])->middleware('permission:employees.manage');
        Route::delete('/employees/{employee}/contacts/{contact}', [EmployeeController::class, 'deleteContact'])->middleware('permission:employees.manage');
        Route::get('/employees/{employee}/dependents', [EmployeeController::class, 'dependents']);
        Route::post('/employees/{employee}/dependents', [EmployeeController::class, 'storeDependent']);
        Route::delete('/employees/{employee}/dependents/{dependent}', [EmployeeController::class, 'destroyDependent']);
        Route::post('/employees/{employee}/histories', [EmployeeController::class, 'addHistory'])->middleware('permission:employees.manage');
        Route::post('/employees/{employee}/documents', [EmployeeController::class, 'uploadDocument'])->middleware('permission:employees.manage');
        Route::get('/employees/{employee}/documents/{employeeDocument}/view', [EmployeeController::class, 'viewDocument']);

        // Audit Logs
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('permission:audit.view');
        Route::get('/audit-logs/summary', [AuditLogController::class, 'summary'])->middleware('permission:audit.view');

        // Leave & Time Management
        Route::prefix('leave')->group(function () {
            Route::get('/types', [LeaveController::class, 'leaveTypes']);
            Route::post('/types', [LeaveController::class, 'storeLeaveType'])->middleware('permission:leave.manage');
            Route::put('/types/{leaveType}', [LeaveController::class, 'updateLeaveType'])->middleware('permission:leave.manage');

            Route::get('/policies', [LeaveController::class, 'policies']);
            Route::post('/policies', [LeaveController::class, 'storePolicy'])->middleware('permission:leave.manage');
            Route::delete('/policies/{leavePolicy}', [LeaveController::class, 'destroyPolicy'])->middleware('permission:leave.manage');

            Route::get('/holidays', [LeaveController::class, 'holidays']);
            Route::post('/holidays', [LeaveController::class, 'storeHoliday'])->middleware('permission:leave.manage');
            Route::put('/holidays/{publicHoliday}', [LeaveController::class, 'updateHoliday'])->middleware('permission:leave.manage');
            Route::delete('/holidays/{publicHoliday}', [LeaveController::class, 'destroyHoliday'])->middleware('permission:leave.manage');

            Route::post('/accrual/run', [LeaveController::class, 'runAccrual'])->middleware('permission:leave.manage');
            Route::get('/balances', [LeaveController::class, 'balances']);
            Route::get('/calendar', [LeaveController::class, 'teamCalendar']);

            Route::get('/requests', [LeaveController::class, 'requests']);
            Route::post('/requests', [LeaveController::class, 'storeRequest']);
            Route::post('/requests/{leaveRequest}/decide', [LeaveController::class, 'decideRequest'])->middleware('permission:leave.approve');
            Route::post('/requests/{leaveRequest}/cancel', [LeaveController::class, 'cancelRequest']);
        });

        // Employee Self-Service (ESS) & HR Help Desk
        Route::prefix('ess')->group(function () {
            Route::get('/dashboard', [EssController::class, 'dashboard']);
            Route::get('/profile-requests', [EssController::class, 'profileChangeRequests']);
            Route::post('/profile-requests', [EssController::class, 'submitProfileChange']);
            Route::post('/profile-requests/{profileChangeRequest}/review', [EssController::class, 'reviewProfileChange'])->middleware('permission:employees.manage');

            Route::get('/announcements', [EssController::class, 'announcements']);
            Route::post('/announcements', [EssController::class, 'storeAnnouncement'])->middleware('permission:ess.manage');

            Route::get('/policies', [EssController::class, 'policies']);
            Route::post('/policies/{hrPolicy}/acknowledge', [EssController::class, 'acknowledgePolicy']);

            Route::get('/knowledge-base', [EssController::class, 'knowledgeBase']);

            Route::get('/tickets', [EssController::class, 'tickets']);
            Route::post('/tickets', [EssController::class, 'storeTicket']);
            Route::patch('/tickets/{helpdeskTicket}', [EssController::class, 'updateTicket'])->middleware('permission:ess.manage');
            Route::post('/tickets/{helpdeskTicket}/comments', [EssController::class, 'addTicketComment']);
        });

        // Phase 2: Attendance, Shifts, Overtime & Timesheets (Tasks 9-10)
        Route::prefix('attendance')->group(function () {
            Route::get('/geo-fences', [AttendanceController::class, 'geoFences']);
            Route::post('/geo-fences', [AttendanceController::class, 'storeGeoFence'])->middleware('permission:organization.manage');
            Route::get('/logs', [AttendanceController::class, 'logs']);
            Route::get('/team', [AttendanceController::class, 'teamAttendance'])->middleware('permission:leave.approve');
            Route::post('/mark', [AttendanceController::class, 'markAttendance'])->middleware('permission:leave.approve');
            Route::post('/import', [AttendanceController::class, 'bulkImport'])->middleware('permission:organization.manage');
            Route::get('/reports', [AttendanceController::class, 'reports'])->middleware('permission:leave.approve');
            Route::post('/clock-in', [AttendanceController::class, 'clockIn']);
            Route::post('/clock-out', [AttendanceController::class, 'clockOut']);
            Route::get('/exceptions', [AttendanceController::class, 'exceptions']);

            Route::get('/shifts', [AttendanceController::class, 'shifts']);
            Route::post('/shifts', [AttendanceController::class, 'storeShift'])->middleware('permission:organization.manage');
            Route::post('/shifts/assign', [AttendanceController::class, 'assignShift'])->middleware('permission:organization.manage');

            Route::get('/overtime', [AttendanceController::class, 'overtimeRequests']);
            Route::post('/overtime', [AttendanceController::class, 'storeOvertime']);
            Route::post('/overtime/{overtimeRequest}/decide', [AttendanceController::class, 'decideOvertime'])->middleware('permission:leave.approve');

            Route::get('/timesheets', [AttendanceController::class, 'timesheets']);
            Route::post('/timesheets', [AttendanceController::class, 'storeTimesheet']);
            Route::post('/timesheets/{timesheet}/decide', [AttendanceController::class, 'decideTimesheet'])->middleware('permission:leave.approve');
        });

        // Phase 2: Onboarding & Offboarding (Tasks 11-12)
        Route::prefix('lifecycle')->group(function () {
            Route::get('/onboarding/templates', [OnboardingController::class, 'templates']);
            Route::get('/onboarding/cases', [OnboardingController::class, 'cases']);
            Route::post('/onboarding/cases', [OnboardingController::class, 'storeCase'])->middleware('permission:employees.manage');
            Route::post('/onboarding/tasks/{onboardingTask}/toggle', [OnboardingController::class, 'toggleTask']);
            Route::patch('/onboarding/provisioning/{provisioningRequest}', [OnboardingController::class, 'updateProvisioning'])->middleware('permission:employees.manage');

            Route::get('/offboarding/cases', [OnboardingController::class, 'offboardingCases'])->middleware('permission:employees.manage');
            Route::post('/offboarding/cases', [OnboardingController::class, 'storeOffboarding'])->middleware('permission:employees.manage');
            Route::patch('/offboarding/cases/{offboardingCase}', [OnboardingController::class, 'updateOffboarding'])->middleware('permission:employees.manage');
            Route::post('/offboarding/assets/{assetReturn}/return', [OnboardingController::class, 'markAssetReturned'])->middleware('permission:employees.manage');
            Route::post('/offboarding/auto-deactivate', [OnboardingController::class, 'runAutoDeactivation'])->middleware('permission:employees.manage');

            Route::get('/preboarding/cases', [OnboardingController::class, 'preboardingCases'])->middleware('permission:employees.manage');
            Route::post('/preboarding/cases', [OnboardingController::class, 'storePreboarding'])->middleware('permission:employees.manage');
            Route::patch('/preboarding/cases/{preboardingCase}', [OnboardingController::class, 'updatePreboarding'])->middleware('permission:employees.manage');
            Route::post('/preboarding/milestones/{preboardingMilestone}/toggle', [OnboardingController::class, 'togglePreboardingMilestone'])->middleware('permission:employees.manage');
        });

        // Phase 2: Document & Policy Management + E-Signature (Task 13)
        Route::prefix('documents')->group(function () {
            Route::get('/templates', [DocumentController::class, 'templates']);
            Route::post('/templates', [DocumentController::class, 'storeTemplate'])->middleware('permission:employees.manage');
            Route::put('/templates/{documentTemplate}', [DocumentController::class, 'updateTemplate'])->middleware('permission:employees.manage');
            Route::delete('/templates/{documentTemplate}', [DocumentController::class, 'destroyTemplate'])->middleware('permission:employees.manage');
            Route::get('/', [DocumentController::class, 'index']);
            Route::post('/', [DocumentController::class, 'store'])->middleware('permission:employees.manage');
            Route::put('/{hrDocument}', [DocumentController::class, 'update'])->middleware('permission:employees.manage');
            Route::delete('/{hrDocument}', [DocumentController::class, 'destroy'])->middleware('permission:employees.manage');
            Route::post('/{hrDocument}/versions', [DocumentController::class, 'uploadVersion'])->middleware('permission:employees.manage');
            Route::get('/{hrDocument}/view', [DocumentController::class, 'viewFile']);
            Route::post('/{hrDocument}/request-signature', [DocumentController::class, 'requestSignature'])->middleware('permission:employees.manage');
            Route::get('/signatures', [DocumentController::class, 'signatureRequests']);
            Route::post('/signatures/{signatureRequest}/sign', [DocumentController::class, 'sign']);
            Route::delete('/signatures/{signatureRequest}', [DocumentController::class, 'destroySignatureRequest'])->middleware('permission:employees.manage');
        });

        // Phase 2: Manager Self-Service (Task 14)
        Route::prefix('manager')->group(function () {
            Route::get('/overview', [ManagerController::class, 'overview'])->middleware('permission:leave.approve');
            Route::post('/change-requests', [ManagerController::class, 'initiateChange'])->middleware('permission:leave.approve');
            Route::post('/change-requests/{employeeChangeRequest}/decide', [ManagerController::class, 'decideChange'])->middleware('permission:employees.manage');
        });

        // Phase 2: Payroll, Compensation Reviews, Benefits & Expenses (Tasks 15-16)
        Route::prefix('payroll')->group(function () {
            Route::get('/structures', [PayrollController::class, 'structures'])->middleware('permission:payroll.manage');
            Route::post('/structures', [PayrollController::class, 'storeStructure'])->middleware('permission:payroll.manage');
            Route::get('/runs', [PayrollController::class, 'runs'])->middleware('permission:payroll.manage');
            Route::post('/runs/process', [PayrollController::class, 'processRun'])->middleware('permission:payroll.manage');
            Route::get('/runs/{payrollRun}/export/{type}', [PayrollController::class, 'exportStatutory'])->middleware('permission:payroll.manage');
            Route::get('/payslips', [PayrollController::class, 'payslips']);
            Route::get('/payslips/{payslip}/print', [PayrollController::class, 'printPayslip']);
            Route::get('/ytd-certificate', [PayrollController::class, 'ytdCertificate']);
            Route::get('/config/countries', [PayrollController::class, 'countryProfiles'])->middleware('permission:payroll.manage');
            Route::post('/config/countries', [PayrollController::class, 'storeCountryProfile'])->middleware('permission:payroll.manage');
            Route::post('/config/groups', [PayrollController::class, 'storePayrollGroup'])->middleware('permission:payroll.manage');

            Route::get('/review-cycles', [PayrollController::class, 'reviewCycles'])->middleware('permission:payroll.manage');
            Route::post('/merit-proposals', [PayrollController::class, 'storeProposal'])->middleware('permission:leave.approve');
            Route::post('/merit-proposals/{meritProposal}/decide', [PayrollController::class, 'decideProposal'])->middleware('permission:payroll.manage');

            Route::get('/benefits', [PayrollController::class, 'benefitPlans']);
            Route::post('/benefits/{benefitPlan}/enroll', [PayrollController::class, 'enrollBenefit']);

            Route::get('/expenses', [PayrollController::class, 'expenses']);
            Route::post('/expenses', [PayrollController::class, 'storeExpense']);
            Route::post('/expenses/{expenseClaim}/decide', [PayrollController::class, 'decideExpense'])->middleware('permission:leave.approve');

            Route::get('/loans', [ContractLoanController::class, 'loans']);
            Route::post('/loans', [ContractLoanController::class, 'storeLoan']);
            Route::post('/loans/{employeeLoan}/decide', [ContractLoanController::class, 'decideLoan'])->middleware('permission:leave.approve');
            Route::delete('/loans/{employeeLoan}', [ContractLoanController::class, 'destroyLoan']);
        });

        // Employee Contracts & Probation Tracker (Cambodia FDC / UDC)
        Route::prefix('contracts')->group(function () {
            Route::get('/', [ContractLoanController::class, 'contracts']);
            Route::post('/', [ContractLoanController::class, 'storeContract'])->middleware('permission:employees.manage');
            Route::put('/{employeeContract}', [ContractLoanController::class, 'updateContract'])->middleware('permission:employees.manage');
            Route::delete('/{employeeContract}', [ContractLoanController::class, 'destroyContract'])->middleware('permission:employees.manage');
        });

        // Phase 3: Recruitment & ATS (Tasks 17-19)
        Route::prefix('recruitment')->group(function () {
            Route::get('/overview', [RecruitmentController::class, 'overview'])->middleware('permission:employees.manage');
            Route::post('/requisitions', [RecruitmentController::class, 'storeRequisition'])->middleware('permission:employees.manage');
            Route::put('/requisitions/{jobRequisition}', [RecruitmentController::class, 'updateRequisition'])->middleware('permission:employees.manage');
            Route::delete('/requisitions/{jobRequisition}', [RecruitmentController::class, 'destroyRequisition'])->middleware('permission:employees.manage');
            Route::post('/requisitions/{jobRequisition}/approve', [RecruitmentController::class, 'approveRequisition'])->middleware('permission:employees.manage');
            Route::post('/candidates', [RecruitmentController::class, 'storeCandidate'])->middleware('permission:employees.manage');
            Route::post('/applications/{application}/stage', [RecruitmentController::class, 'moveStage'])->middleware('permission:employees.manage');
            Route::post('/applications/{application}/interviews', [RecruitmentController::class, 'scheduleInterview'])->middleware('permission:employees.manage');
            Route::post('/applications/{application}/offers', [RecruitmentController::class, 'createOffer'])->middleware('permission:employees.manage');
            Route::get('/offers/{offerLetter}/print', [RecruitmentController::class, 'printOffer'])->middleware('permission:employees.manage');
            Route::get('/talent-pool', [RecruitmentController::class, 'talentPool'])->middleware('permission:employees.manage');
            Route::post('/talent-pool', [RecruitmentController::class, 'storeTalentPool'])->middleware('permission:employees.manage');
            Route::delete('/talent-pool/{talentPoolEntry}', [RecruitmentController::class, 'destroyTalentPool'])->middleware('permission:employees.manage');
            Route::get('/referrals', [RecruitmentController::class, 'referrals']);
            Route::post('/referrals', [RecruitmentController::class, 'storeReferral']);
            Route::patch('/referrals/{recruitmentReferral}', [RecruitmentController::class, 'updateReferral'])->middleware('permission:employees.manage');
        });

        // Phase 3: Performance Management (Tasks 20-21)
        Route::prefix('performance')->group(function () {
            Route::get('/overview', [PerformanceController::class, 'overview']);
            Route::post('/goals', [PerformanceController::class, 'storeGoal']);
            Route::patch('/goals/{goal}', [PerformanceController::class, 'updateGoalProgress']);
            Route::post('/feedback', [PerformanceController::class, 'storeFeedback']);
            Route::post('/reviews', [PerformanceController::class, 'storeReview']);
            Route::post('/pips', [PerformanceController::class, 'storePip'])->middleware('permission:leave.approve');
            Route::post('/succession', [PerformanceController::class, 'storeSuccession'])->middleware('permission:employees.manage');
        });

        // Phase 3: Learning & Development (Tasks 22-23)
        Route::prefix('learning')->group(function () {
            Route::get('/overview', [LearningController::class, 'overview']);
            Route::post('/courses', [LearningController::class, 'storeCourse'])->middleware('permission:employees.manage');
            Route::put('/courses/{course}', [LearningController::class, 'updateCourse'])->middleware('permission:employees.manage');
            Route::delete('/courses/{course}', [LearningController::class, 'destroyCourse'])->middleware('permission:employees.manage');
            Route::post('/courses/{course}/enroll', [LearningController::class, 'enroll']);
            Route::patch('/enrollments/{courseEnrollment}', [LearningController::class, 'updateProgress']);
            Route::post('/idps', [LearningController::class, 'storeIdp']);
            Route::post('/certifications', [LearningController::class, 'storeCertification']);
        });

        // Phase 3: Employee Engagement & Surveys (Task 24)
        Route::prefix('engagement')->group(function () {
            Route::get('/overview', [EngagementController::class, 'overview']);
            Route::post('/surveys', [EngagementController::class, 'storeSurvey'])->middleware('permission:ess.manage');
            Route::post('/surveys/{survey}/respond', [EngagementController::class, 'submitResponse']);
            Route::post('/surveys/{survey}/action-plans', [EngagementController::class, 'storeActionPlan'])->middleware('permission:ess.manage');
            Route::post('/recognitions', [EngagementController::class, 'storeRecognition']);
        });

        // Phase 4: Compliance, GDPR, Workflows & Notifications (Tasks 25-26)
        Route::prefix('compliance')->group(function () {
            Route::get('/overview', [ComplianceWorkflowController::class, 'complianceOverview']);
            Route::post('/consents', [ComplianceWorkflowController::class, 'updateConsent']);
            Route::post('/retention/run', [ComplianceWorkflowController::class, 'runRetentionCheck'])->middleware('permission:audit.view');
        });

        Route::prefix('workflows')->group(function () {
            Route::get('/', [ComplianceWorkflowController::class, 'workflows']);
            Route::post('/', [ComplianceWorkflowController::class, 'storeWorkflow'])->middleware('permission:rbac.manage');
        });

        Route::prefix('notifications')->group(function () {
            Route::get('/', [ComplianceWorkflowController::class, 'notifications']);
            Route::post('/read-all', [ComplianceWorkflowController::class, 'markAllNotificationsRead']);
            Route::post('/{appNotification}/read', [ComplianceWorkflowController::class, 'markNotificationRead']);
        });

        // Phase 4: HR Analytics, Custom Reports & Predictive/Conversational AI (Tasks 27-28)
        Route::prefix('analytics')->middleware('permission:audit.view')->group(function () {
            Route::get('/hr', [AnalyticsAiController::class, 'hrAnalytics']);
            Route::post('/reports', [AnalyticsAiController::class, 'storeCustomReport']);
            Route::get('/reports/{customReport}/run', [AnalyticsAiController::class, 'runCustomReport']);
            Route::get('/reports/{customReport}/export/{format}', [AnalyticsAiController::class, 'exportCustomReport']);
            Route::delete('/reports/{customReport}', [AnalyticsAiController::class, 'destroyCustomReport']);
        });
        Route::post('/ai/assistant', [AnalyticsAiController::class, 'aiAssistant']);

        // Phase 4: Integrations, Accounting Sync, Webhooks & MCP Server (Tasks 29-30)
        Route::prefix('integrations')->group(function () {
            Route::get('/overview', [IntegrationMcpController::class, 'overview'])->middleware('permission:rbac.view');
            Route::patch('/connectors/{integrationConnector}', [IntegrationMcpController::class, 'toggleConnector'])->middleware('permission:rbac.manage');
            Route::post('/webhooks', [IntegrationMcpController::class, 'storeWebhook'])->middleware('permission:rbac.manage');
            Route::get('/accounting/journal', [IntegrationMcpController::class, 'accountingJournalExport'])->middleware('permission:payroll.manage');
        });
        Route::get('/mcp/tools', [IntegrationMcpController::class, 'mcpTools']);
        Route::post('/mcp/call', [IntegrationMcpController::class, 'mcpCall']);

        // Phase 8: Company Branding, Notification Channels, Asset Registry & Global Search (Tasks 37, 38, 40, 41)
        Route::get('/settings/company', [EnterpriseController::class, 'companySettings']);
        Route::put('/settings/company', [EnterpriseController::class, 'updateCompanySettings'])->middleware('permission:rbac.manage');
        Route::post('/settings/company/logo', [EnterpriseController::class, 'uploadCompanyLogo'])->middleware('permission:rbac.manage');
        Route::get('/settings/security-policy', [EnterpriseController::class, 'securityPolicy'])->middleware('permission:rbac.view');
        Route::put('/settings/security-policy', [EnterpriseController::class, 'updateSecurityPolicy'])->middleware('permission:rbac.manage');
        Route::get('/settings/hr-rules', [EnterpriseController::class, 'hrRules'])->middleware('permission:rbac.view');
        Route::put('/settings/hr-rules', [EnterpriseController::class, 'updateHrRules'])->middleware('permission:rbac.manage');
        Route::get('/settings/maintenance/backups', [EnterpriseController::class, 'listBackups'])->middleware('permission:rbac.manage');
        Route::post('/settings/maintenance/backup', [EnterpriseController::class, 'triggerBackup'])->middleware('permission:rbac.manage');
        Route::post('/settings/maintenance/offboarding-deactivate', [EnterpriseController::class, 'triggerOffboardingDeactivate'])->middleware('permission:rbac.manage');

        Route::get('/settings/notification-channels', [EnterpriseController::class, 'notificationChannels'])->middleware('permission:rbac.manage');
        Route::put('/settings/notification-channels/{channel}', [EnterpriseController::class, 'updateNotificationChannel'])->middleware('permission:rbac.manage');
        Route::post('/settings/notification-channels/{channel}/test', [EnterpriseController::class, 'testNotificationChannel'])->middleware('permission:rbac.manage');
        Route::get('/auth/notification-preferences', [EnterpriseController::class, 'userNotificationPreferences']);
        Route::put('/auth/notification-preferences', [EnterpriseController::class, 'updateUserNotificationPreferences']);

        Route::get('/assets', [EnterpriseController::class, 'assets']);
        Route::post('/assets', [EnterpriseController::class, 'storeAsset'])->middleware('permission:employees.manage');
        Route::put('/assets/{companyAsset}', [EnterpriseController::class, 'updateAsset'])->middleware('permission:employees.manage');
        Route::post('/assets/{companyAsset}/assign', [EnterpriseController::class, 'assignAsset'])->middleware('permission:employees.manage');
        Route::post('/assets/{companyAsset}/return', [EnterpriseController::class, 'returnAsset'])->middleware('permission:employees.manage');
        Route::delete('/assets/{companyAsset}', [EnterpriseController::class, 'destroyAsset'])->middleware('permission:employees.manage');

        Route::get('/search', [EnterpriseController::class, 'globalSearch']);

        // Tasks 56-59: Bilingual Letter Generator, Shift Roster/Swaps, Company Calendar, XLSX Export & Bulk Approvals
        Route::get('/documents/letters/generate', [HrExtrasController::class, 'generateLetter']);
        Route::get('/attendance/roster', [HrExtrasController::class, 'shiftRoster']);
        Route::post('/attendance/shift-swaps', [HrExtrasController::class, 'storeShiftSwap']);
        Route::post('/attendance/shift-swaps/{shiftSwapRequest}/decide', [HrExtrasController::class, 'decideShiftSwap'])->middleware('permission:leave.approve');
        Route::get('/calendar/events', [HrExtrasController::class, 'companyCalendar']);
        Route::get('/exports/xlsx/{dataset}', [HrExtrasController::class, 'exportXlsx']);
        Route::post('/approvals/bulk-decide', [HrExtrasController::class, 'bulkDecide'])->middleware('permission:leave.approve');

        // Task 61: Organization Chat (Channels, Direct Messages & Attachments)
        Route::prefix('chat')->group(function () {
            Route::get('/channels', [ChatController::class, 'channels']);
            Route::post('/channels', [ChatController::class, 'storeChannel'])->middleware('permission:leave.approve');
            Route::post('/direct', [ChatController::class, 'startDirect']);
            Route::get('/channels/{chatChannel}/messages', [ChatController::class, 'messages']);
            Route::post('/channels/{chatChannel}/messages', [ChatController::class, 'sendMessage']);
            Route::delete('/messages/{chatMessage}', [ChatController::class, 'destroyMessage']);
            Route::get('/attachments/{chatMessage}', [ChatController::class, 'downloadAttachment']);
        });
    });
});
