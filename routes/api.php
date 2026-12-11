<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\IntegrationApiController;
use App\Http\Middleware\AuthenticateApiClient;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Health & Capabilities
    Route::get('/health', [IntegrationApiController::class, 'health'])
        ->middleware(AuthenticateApiClient::class);
    Route::get('/client/capabilities', [IntegrationApiController::class, 'health'])
        ->middleware(AuthenticateApiClient::class);

    // Mobile ESS Auth & Self Profile
    Route::post('/auth/mobile-login', [IntegrationApiController::class, 'mobileLogin'])
        ->middleware(AuthenticateApiClient::class.':employees:read');
    Route::get('/me', [IntegrationApiController::class, 'me'])
        ->middleware(AuthenticateApiClient::class.':employees:read');

    // Organization (ERP, POS, Inventory, BI)
    Route::middleware(AuthenticateApiClient::class.':org:read')->group(function (): void {
        Route::get('/organization/entities', [IntegrationApiController::class, 'entities']);
        Route::get('/organization/branches', [IntegrationApiController::class, 'branches']);
        Route::get('/organization/departments', [IntegrationApiController::class, 'departments']);
        Route::get('/organization/cost-centres', [IntegrationApiController::class, 'costCentres']);
    });

    // Employees (Read + Create + Update + Terminate)
    Route::middleware(AuthenticateApiClient::class.':employees:read')->group(function (): void {
        Route::get('/employees', [IntegrationApiController::class, 'employees']);
        Route::get('/employees/{uuid}', [IntegrationApiController::class, 'employeeShow']);
    });
    Route::middleware(AuthenticateApiClient::class.':employees:write')->group(function (): void {
        Route::post('/employees', [IntegrationApiController::class, 'employeeStore']);
        Route::patch('/employees/{uuid}', [IntegrationApiController::class, 'employeeUpdate']);
        Route::post('/employees/{uuid}/terminate', [IntegrationApiController::class, 'employeeTerminate']);
    });

    // Attendance, Shifts, Holidays, Timesheets & Overtime (POS, Biometric, Mobile)
    Route::middleware(AuthenticateApiClient::class.':attendance:read')->group(function (): void {
        Route::get('/attendance/shifts', [IntegrationApiController::class, 'shifts']);
        Route::get('/attendance/holidays', [IntegrationApiController::class, 'holidays']);
        Route::get('/attendance/records', [IntegrationApiController::class, 'attendanceRecords']);
        Route::get('/attendance/timesheets', [IntegrationApiController::class, 'timesheets']);
        Route::get('/attendance/overtime', [IntegrationApiController::class, 'overtimeRequests']);
    });
    Route::middleware(AuthenticateApiClient::class.':attendance:write')->group(function (): void {
        Route::post('/attendance/clock', [IntegrationApiController::class, 'clockPunch']);
        Route::post('/attendance/bulk-punches', [IntegrationApiController::class, 'bulkPunches']);
        Route::post('/attendance/timesheets', [IntegrationApiController::class, 'createTimesheet']);
        Route::post('/attendance/overtime', [IntegrationApiController::class, 'createOvertimeRequest']);
    });

    // Leave (Read, Submit & Manager Approve/Reject)
    Route::middleware(AuthenticateApiClient::class.':leave:read')->group(function (): void {
        Route::get('/leave/balances', [IntegrationApiController::class, 'leaveBalances']);
        Route::get('/leave/requests', [IntegrationApiController::class, 'leaveRequests']);
    });
    Route::post('/leave/requests', [IntegrationApiController::class, 'createLeaveRequest'])
        ->middleware(AuthenticateApiClient::class.':leave:write');
    Route::post('/leave/requests/{uuid}/decide', [IntegrationApiController::class, 'decideLeaveRequest'])
        ->middleware(AuthenticateApiClient::class.':leave:approve');

    // Unified Approvals Inbox (Mobile Manager App)
    Route::get('/approvals', [IntegrationApiController::class, 'approvalsIndex'])
        ->middleware(AuthenticateApiClient::class.':approvals:read');
    Route::post('/approvals/{uuid}/act', [IntegrationApiController::class, 'actOnApproval'])
        ->middleware(AuthenticateApiClient::class.':approvals:write');

    // Payroll (ERP / Accounting)
    Route::middleware(AuthenticateApiClient::class.':payroll:read')->group(function (): void {
        Route::get('/payroll/runs', [IntegrationApiController::class, 'payrollRuns']);
        Route::get('/payroll/runs/{uuid}/payslips', [IntegrationApiController::class, 'payrollRunPayslips']);
    });

    // Expenses (Read, Submit & Approve)
    Route::get('/expenses/claims', [IntegrationApiController::class, 'expenseClaims'])
        ->middleware(AuthenticateApiClient::class.':expenses:read');
    Route::post('/expenses/claims', [IntegrationApiController::class, 'createExpenseClaim'])
        ->middleware(AuthenticateApiClient::class.':expenses:write');
    Route::post('/expenses/claims/{uuid}/decide', [IntegrationApiController::class, 'decideExpenseClaim'])
        ->middleware(AuthenticateApiClient::class.':expenses:approve');

    // Recruitment & Offboarding (Job Boards & Inventory/IT Asset Clearances)
    Route::get('/recruitment/openings', [IntegrationApiController::class, 'recruitmentOpenings'])
        ->middleware(AuthenticateApiClient::class.':recruitment:read');
    Route::post('/recruitment/applications', [IntegrationApiController::class, 'submitRecruitmentApplication'])
        ->middleware(AuthenticateApiClient::class.':recruitment:write');
    Route::get('/recruitment/offboardings', [IntegrationApiController::class, 'offboardings'])
        ->middleware(AuthenticateApiClient::class.':employees:read');

    // Performance, Certifications & BI Reports
    Route::get('/talent/goals', [IntegrationApiController::class, 'talentGoals'])
        ->middleware(AuthenticateApiClient::class.':employees:read');
    Route::get('/talent/certifications', [IntegrationApiController::class, 'certifications'])
        ->middleware(AuthenticateApiClient::class.':employees:read');
    Route::middleware(AuthenticateApiClient::class.':reports:export')->group(function (): void {
        Route::get('/reports/headcount', [IntegrationApiController::class, 'headcountReport']);
        Route::get('/reports/payroll-summary', [IntegrationApiController::class, 'payrollSummaryReport']);
    });
});
