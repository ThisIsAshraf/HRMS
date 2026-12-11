<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\IntegrationApiController;
use App\Http\Middleware\AuthenticateApiClient;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', [IntegrationApiController::class, 'health'])
        ->middleware(AuthenticateApiClient::class);

    Route::get('/client/capabilities', [IntegrationApiController::class, 'health'])
        ->middleware(AuthenticateApiClient::class);

    Route::middleware(AuthenticateApiClient::class.':org:read')->group(function (): void {
        Route::get('/organization/entities', [IntegrationApiController::class, 'entities']);
        Route::get('/organization/branches', [IntegrationApiController::class, 'branches']);
        Route::get('/organization/departments', [IntegrationApiController::class, 'departments']);
        Route::get('/organization/cost-centres', [IntegrationApiController::class, 'costCentres']);
    });

    Route::middleware(AuthenticateApiClient::class.':employees:read')->group(function (): void {
        Route::get('/employees', [IntegrationApiController::class, 'employees']);
        Route::get('/employees/{uuid}', [IntegrationApiController::class, 'employeeShow']);
    });

    Route::get('/attendance/shifts', [IntegrationApiController::class, 'shifts'])
        ->middleware(AuthenticateApiClient::class.':attendance:read');
    Route::get('/attendance/records', [IntegrationApiController::class, 'attendanceRecords'])
        ->middleware(AuthenticateApiClient::class.':attendance:read');
    Route::post('/attendance/clock', [IntegrationApiController::class, 'clockPunch'])
        ->middleware(AuthenticateApiClient::class.':attendance:write');
    Route::post('/attendance/bulk-punches', [IntegrationApiController::class, 'bulkPunches'])
        ->middleware(AuthenticateApiClient::class.':attendance:write');

    Route::get('/leave/balances', [IntegrationApiController::class, 'leaveBalances'])
        ->middleware(AuthenticateApiClient::class.':leave:read');
    Route::get('/leave/requests', [IntegrationApiController::class, 'leaveRequests'])
        ->middleware(AuthenticateApiClient::class.':leave:read');
    Route::post('/leave/requests', [IntegrationApiController::class, 'createLeaveRequest'])
        ->middleware(AuthenticateApiClient::class.':leave:write');

    Route::middleware(AuthenticateApiClient::class.':payroll:read')->group(function (): void {
        Route::get('/payroll/runs', [IntegrationApiController::class, 'payrollRuns']);
        Route::get('/payroll/runs/{uuid}/payslips', [IntegrationApiController::class, 'payrollRunPayslips']);
    });

    Route::get('/expenses/claims', [IntegrationApiController::class, 'expenseClaims'])
        ->middleware(AuthenticateApiClient::class.':expenses:read');
    Route::post('/expenses/claims', [IntegrationApiController::class, 'createExpenseClaim'])
        ->middleware(AuthenticateApiClient::class.':expenses:write');
});
