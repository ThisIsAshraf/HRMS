<?php

declare(strict_types=1);

use App\Http\Controllers\Administration\AuditController;
use App\Http\Controllers\Administration\BackupController;
use App\Http\Controllers\Administration\FormsAndCertificatesController;
use App\Http\Controllers\Administration\SystemSettingsController;
use App\Http\Controllers\Administration\DocumentTypeSettingsController;
use App\Http\Controllers\Administration\UserAccessController;
use App\Http\Controllers\Administration\WorkflowAndConfigController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\MfaController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\Banking\BankingController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Documents\DocumentController;
use App\Http\Controllers\EmployeeCore\EmployeeController;
use App\Http\Controllers\EmployeeCore\EmployeeContractManagerController;
use App\Http\Controllers\Ess\EssPortalController;
use App\Http\Controllers\LeaveAttendance\LeaveAndAttendanceController;
use App\Http\Controllers\Organization\OrgChartController;
use App\Http\Controllers\Organization\OrganizationController;
use App\Http\Controllers\Payroll\PayrollController;
use App\Http\Controllers\Recruitment\OfferLetterController;
use App\Http\Controllers\Recruitment\OfferOnboardingIntakeController;
use App\Http\Controllers\Recruitment\RecruitmentAndLifecycleController;
use App\Http\Controllers\Reporting\ReportingController;
use App\Http\Controllers\TalentExpenses\TalentAndExpensesController;
use App\Http\Controllers\Organization\GeoMasterController;
use App\Http\Controllers\Organization\CompanyHierarchyController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn() => redirect()->route('dashboard'));

// Public Candidate Offer Letter & Remote IT Policy E-Signature Portal (No login required)
Route::get('/offer/sign/{token}', [OfferLetterController::class, 'showPublicSign'])->name('offer.public.show');
Route::post('/offer/sign/{token}', [OfferLetterController::class, 'submitPublicSign'])->name('offer.public.submit');
Route::get('/offer/sign/{token}/pdf', [OfferLetterController::class, 'downloadPublicSignedPdf'])->name('offer.public.pdf');
Route::get('/offer/intake/{token}', [OfferOnboardingIntakeController::class, 'showPublic'])->name('offer.intake.show');
Route::post('/offer/intake/{token}', [OfferOnboardingIntakeController::class, 'submitPublic'])->name('offer.intake.submit');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::get('/auth/sso/{provider}/redirect', [SsoController::class, 'redirect'])->name('sso.redirect');
    Route::get('/auth/sso/{provider}/callback', [SsoController::class, 'callback'])->name('sso.callback');

    Route::get('/auth/mfa/challenge', [MfaController::class, 'showChallenge'])->name('mfa.challenge');
    Route::post('/auth/mfa/challenge', [MfaController::class, 'verifyChallenge'])->name('mfa.verify');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/auth/mfa/setup', [MfaController::class, 'showSetup'])->name('mfa.setup');
    Route::post('/auth/mfa/setup', [MfaController::class, 'confirmSetup'])->name('mfa.confirm');
    Route::post('/auth/mfa/disable', [MfaController::class, 'disable'])->name('mfa.disable');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/organization/legal-entities/{uuid}', [DashboardController::class, 'showLegalEntity'])
        ->name('organization.legal-entities.show');

        Route::post('/ess/change-requests/{uuid}/approve', [\App\Http\Controllers\Ess\EssChangeRequestController::class, 'approve'])->name('ess.change-requests.approve');
    Route::post('/ess/change-requests/{uuid}/reject', [\App\Http\Controllers\Ess\EssChangeRequestController::class, 'reject'])->name('ess.change-requests.reject');
    Route::delete('/ess/change-requests/{uuid}', [\App\Http\Controllers\Ess\EssChangeRequestController::class, 'destroy'])->name('ess.change-requests.destroy');
    // Employee Self-Service (ESS) Portal, Full Profile Editor & Announcements
    Route::get('/ess', [EssPortalController::class, 'index'])->name('ess.index');
    Route::post('/ess/announcements', [EssPortalController::class, 'storeAnnouncement'])->name('ess.announcements.store');
    Route::post('/ess/requests', [EssPortalController::class, 'storeHrRequest'])->name('ess.requests.store');
    Route::post('/ess/requests/{uuid}/resolve', [EssPortalController::class, 'resolveHrRequest'])->name('ess.requests.resolve');
    Route::post('/ess/profile', [EssPortalController::class, 'updateProfile'])->name('ess.profile.update');
    Route::post('/ess/profile/avatar', [EssPortalController::class, 'updateAvatar'])->name('ess.profile.avatar');
    Route::delete('/ess/profile/avatar', [EssPortalController::class, 'destroyAvatar'])->name('ess.profile.avatar.destroy');
    Route::post('/ess/profile/password', [EssPortalController::class, 'updatePassword'])->name('ess.profile.password');
    Route::post('/ess/profile/bank', [EssPortalController::class, 'updateBankDetails'])->name('ess.profile.bank');
    Route::patch('/ess/profile/bank/{id}', [EssPortalController::class, 'editBankAccount'])->name('ess.profile.bank.update');
    Route::post('/ess/profile/bank/{id}/primary', [EssPortalController::class, 'setPrimaryBankAccount'])->name('ess.profile.bank.primary');
    Route::delete('/ess/profile/bank/{id}', [EssPortalController::class, 'destroyBankAccount'])->name('ess.profile.bank.destroy');
    Route::post('/ess/profile/documents', [EssPortalController::class, 'uploadDocument'])->name('ess.profile.documents.store');
    Route::get('/ess/profile/documents/{uuid}/download', [EssPortalController::class, 'downloadDocument'])->name('ess.profile.documents.download');
    Route::get('/ess/profile/documents/{uuid}/preview', [\App\Http\Controllers\Ess\EssDocumentController::class, 'preview'])->name('ess.profile.documents.preview');
    Route::get('/ess/change-requests/{uuid}/staged-photo', [\App\Http\Controllers\Ess\EssChangeRequestController::class, 'stagedPhoto'])->name('ess.change-requests.staged-photo');
    Route::post('/ess/profile/family', [\App\Http\Controllers\Ess\EssFamilyAndReferenceController::class, 'storeFamily'])->name('ess.profile.family.store');
    Route::match(['POST', 'PATCH'], '/ess/profile/family/{type}/{id}', [\App\Http\Controllers\Ess\EssFamilyAndReferenceController::class, 'updateFamily'])->name('ess.profile.family.update');
    Route::delete('/ess/profile/family/{type}/{id}', [\App\Http\Controllers\Ess\EssFamilyAndReferenceController::class, 'destroyFamily'])->name('ess.profile.family.destroy');
    Route::post('/ess/profile/references', [\App\Http\Controllers\Ess\EssFamilyAndReferenceController::class, 'storeReference'])->name('ess.profile.references.store');
    Route::patch('/ess/profile/references/{id}', [\App\Http\Controllers\Ess\EssFamilyAndReferenceController::class, 'updateReference'])->name('ess.profile.references.update');
    Route::delete('/ess/profile/references/{id}', [\App\Http\Controllers\Ess\EssFamilyAndReferenceController::class, 'destroyReference'])->name('ess.profile.references.destroy');

    // Unified Approvals Inbox & Delegations
    Route::get('/approvals', [WorkflowAndConfigController::class, 'approvalsInbox'])->name('approvals.index');
    Route::post('/approvals/{uuid}/act', [WorkflowAndConfigController::class, 'actOnApproval'])->name('approvals.act');
    Route::post('/approvals/notifications/{id}/dismiss', [WorkflowAndConfigController::class, 'dismissNotification'])->name('approvals.notifications.dismiss');
    Route::post('/approvals/notifications/clear', [WorkflowAndConfigController::class, 'clearNotifications'])->name('approvals.notifications.clear');
    Route::post('/administration/delegations', [WorkflowAndConfigController::class, 'storeDelegation'])->name('administration.delegations.store');

    // Organization Management (Full CRUD + Paginated Views)
    Route::get('/organization', [OrganizationController::class, 'index'])->name('organization.index');
    Route::get('/organization/org-chart', [OrgChartController::class, 'index'])->name('organization.org-chart');
    Route::get('/organization/org-chart/export/excel', [OrgChartController::class, 'exportExcel'])->name('organization.org-chart.export.excel');
    Route::get('/organization/org-chart/export/pdf', [OrgChartController::class, 'exportPdf'])->name('organization.org-chart.export.pdf');
    Route::post('/organization/legal-entities', [OrganizationController::class, 'storeLegalEntity'])->name('organization.legal-entities.store');
    Route::patch('/organization/legal-entities/{id}', [OrganizationController::class, 'updateLegalEntity'])->name('organization.legal-entities.update');
    Route::delete('/organization/legal-entities/{id}', [OrganizationController::class, 'destroyLegalEntity'])->name('organization.legal-entities.destroy');
    Route::post('/organization/branches', [OrganizationController::class, 'storeBranch'])->name('organization.branches.store');
    Route::patch('/organization/branches/{id}', [OrganizationController::class, 'updateBranch'])->name('organization.branches.update');
    Route::delete('/organization/branches/{id}', [OrganizationController::class, 'destroyBranch'])->name('organization.branches.destroy');
    Route::post('/organization/departments', [OrganizationController::class, 'storeDepartment'])->name('organization.departments.store');
    Route::patch('/organization/departments/{id}', [OrganizationController::class, 'updateDepartment'])->name('organization.departments.update');
    Route::delete('/organization/departments/{id}', [OrganizationController::class, 'destroyDepartment'])->name('organization.departments.destroy');
    Route::post('/organization/teams', [OrganizationController::class, 'storeTeam'])->name('organization.teams.store');
    Route::patch('/organization/teams/{id}', [OrganizationController::class, 'updateTeam'])->name('organization.teams.update');
    Route::delete('/organization/teams/{id}', [OrganizationController::class, 'destroyTeam'])->name('organization.teams.destroy');
    Route::post('/organization/cost-centres', [OrganizationController::class, 'storeCostCentre'])->name('organization.cost-centres.store');
    Route::patch('/organization/cost-centres/{id}', [OrganizationController::class, 'updateCostCentre'])->name('organization.cost-centres.update');
    Route::delete('/organization/cost-centres/{id}', [OrganizationController::class, 'destroyCostCentre'])->name('organization.cost-centres.destroy');
    Route::post('/organization/projects', [OrganizationController::class, 'storeProject'])->name('organization.projects.store');
    Route::patch('/organization/projects/{id}', [OrganizationController::class, 'updateProject'])->name('organization.projects.update');
    Route::delete('/organization/projects/{id}', [OrganizationController::class, 'destroyProject'])->name('organization.projects.destroy');
    Route::post('/organization/projects/assign', [OrganizationController::class, 'assignProject'])->name('organization.projects.assign');
    Route::delete('/organization/projects/assignments/{id}', [OrganizationController::class, 'destroyProjectAssignment'])->name('organization.projects.assignments.destroy');
    Route::post('/organization/job-grades', [OrganizationController::class, 'storeJobGrade'])->name('organization.job-grades.store');
    Route::patch('/organization/job-grades/{id}', [OrganizationController::class, 'updateJobGrade'])->name('organization.job-grades.update');
    Route::delete('/organization/job-grades/{id}', [OrganizationController::class, 'destroyJobGrade'])->name('organization.job-grades.destroy');
    Route::post('/organization/job-positions', [OrganizationController::class, 'storeJobPosition'])->name('organization.job-positions.store');
    Route::patch('/organization/job-positions/{id}', [OrganizationController::class, 'updateJobPosition'])->name('organization.job-positions.update');
    Route::delete('/organization/job-positions/{id}', [OrganizationController::class, 'destroyJobPosition'])->name('organization.job-positions.destroy');
    Route::post('/organization/countries', [GeoMasterController::class, 'storeCountry'])->name('organization.countries.store');
    Route::patch('/organization/countries/{id}', [GeoMasterController::class, 'updateCountry'])->name('organization.countries.update');
    Route::delete('/organization/countries/{id}', [GeoMasterController::class, 'destroyCountry'])->name('organization.countries.destroy');
    Route::post('/organization/currencies', [GeoMasterController::class, 'storeCurrency'])->name('organization.currencies.store');
    Route::patch('/organization/currencies/{id}', [GeoMasterController::class, 'updateCurrency'])->name('organization.currencies.update');
    Route::delete('/organization/currencies/{id}', [GeoMasterController::class, 'destroyCurrency'])->name('organization.currencies.destroy');
    Route::post('/organization/companies', [CompanyHierarchyController::class, 'store'])->name('organization.companies.store');
    Route::patch('/organization/companies/{id}', [CompanyHierarchyController::class, 'update'])->name('organization.companies.update');
    Route::delete('/organization/companies/{id}', [CompanyHierarchyController::class, 'destroy'])->name('organization.companies.destroy');
    Route::post('/organization/companies/{id}/provision', [CompanyHierarchyController::class, 'provision'])->name('organization.companies.provision');

    // Employee Core & 360° Lifecycle
    Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
    Route::get('/employees/live-search', [\App\Http\Controllers\EmployeeCore\EmployeeDirectorySearchController::class, 'suggest'])->name('employees.live-search');
    Route::get('/employees/create', [EmployeeController::class, 'create'])->name('employees.create');
    Route::get('/employees/existing-persons/search', [\App\Http\Controllers\EmployeeCore\ExistingPersonLookupController::class, 'search'])->name('employees.existing-persons.search');
    Route::post('/administration/settings/hire-form-policy', [\App\Http\Controllers\EmployeeCore\ExistingPersonLookupController::class, 'updatePolicy'])->name('administration.settings.hire-form-policy.update');
    Route::post('/administration/settings/hire-form-policy/cleanup-orphans', [\App\Http\Controllers\EmployeeCore\ExistingPersonLookupController::class, 'cleanupOrphans'])->name('administration.settings.hire-form-policy.cleanup');
    Route::get('/employees/bulk-template', [EmployeeController::class, 'downloadBulkTemplate'])->name('employees.bulk-template');
    Route::get('/employees/export', [\App\Http\Controllers\EmployeeCore\EmployeeController::class, 'exportEmployees'])->name('employees.export');
    Route::post('/employees/bulk-import', [EmployeeController::class, 'bulkImport'])->name('employees.bulk-import');
    Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
    Route::get('/employees/{uuid}', [EmployeeController::class, 'show'])->name('employees.show');
    Route::post('/employees/{uuid}/photo', [\App\Http\Controllers\EmployeeCore\EmployeePhotoController::class, 'store'])->name('employees.photo.store');
    Route::get('/employees/{uuid}/photo', [EmployeeController::class, 'showPhoto'])->name('employees.photo.show');
    Route::delete('/employees/{uuid}/photo', [\App\Http\Controllers\EmployeeCore\EmployeePhotoController::class, 'destroy'])->name('employees.photo.destroy');
    Route::post('/employees/{uuid}/personal', [EmployeeController::class, 'updatePersonal'])->name('employees.personal.update');
    Route::match(['post', 'patch'], '/employees/{uuid}/gender', [\App\Http\Controllers\EmployeeCore\EmployeeGenderController::class, 'update'])->name('employees.gender.update');
    Route::delete('/employees/{uuid}/gender', [\App\Http\Controllers\EmployeeCore\EmployeeGenderController::class, 'destroy'])->name('employees.gender.destroy');
    Route::match(['post', 'patch'], '/employees/{uuid}/name', [\App\Http\Controllers\EmployeeCore\EmployeeNameController::class, 'update'])->name('employees.name.update');
    Route::delete('/employees/{uuid}/name/{field}', [\App\Http\Controllers\EmployeeCore\EmployeeNameController::class, 'clearField'])->name('employees.name.clear');
    Route::post('/employees/{uuid}/contacts', [EmployeeController::class, 'storeContact'])->name('employees.contacts.store');
    Route::post('/employees/{uuid}/addresses', [EmployeeController::class, 'storeAddress'])->name('employees.addresses.store');
    Route::post('/employees/{uuid}/status', [EmployeeController::class, 'updateStatus'])->name('employees.status.update');
    Route::match(['post', 'patch'], '/employees/{uuid}/hire-date', [\App\Http\Controllers\EmployeeCore\EmployeeHireDateController::class, 'update'])->name('employees.hire-date.update');
    Route::post('/employees/{uuid}/confirm-probation', [EmployeeController::class, 'confirmProbation'])->name('employees.probation.confirm');
    Route::delete('/employees/{uuid}', [EmployeeController::class, 'destroy'])->name('employees.destroy');
    Route::delete('/employees/{uuid}/sub/{type}/{id}', [EmployeeController::class, 'deleteSubRecord'])->name('employees.sub.delete');
    Route::patch('/employees/{uuid}/sub/{type}/{id}', [EmployeeController::class, 'updateSubRecord'])->name('employees.sub.update');
    Route::post('/employees/{uuid}/assignments', [EmployeeController::class, 'changeAssignment'])->name('employees.assignments.store');
    Route::post('/employees/{uuid}/terminate', [EmployeeController::class, 'terminate'])->name('employees.terminate');
    Route::post('/employees/{uuid}/emergency-contacts', [EmployeeController::class, 'storeEmergencyContact'])->name('employees.emergency-contacts.store');
    Route::post('/employees/{uuid}/dependents', [EmployeeController::class, 'storeDependent'])->name('employees.dependents.store');
    Route::post('/employees/{uuid}/family-records/emergency', [\App\Http\Controllers\EmployeeCore\EmployeeFamilyRecordController::class, 'storeEmergency'])->name('employees.family-records.emergency.store');
    Route::post('/employees/{uuid}/family-records/dependent', [\App\Http\Controllers\EmployeeCore\EmployeeFamilyRecordController::class, 'storeDependent'])->name('employees.family-records.dependent.store');
    Route::match(['POST', 'PATCH'], '/employees/{uuid}/family-records/{kind}/{id}', [\App\Http\Controllers\EmployeeCore\EmployeeFamilyRecordController::class, 'update'])->name('employees.family-records.update');
    Route::delete('/employees/{uuid}/family-records/{kind}/{id}', [\App\Http\Controllers\EmployeeCore\EmployeeFamilyRecordController::class, 'destroy'])->name('employees.family-records.destroy');
    Route::get('/employees/{uuid}/family-records/{kind}/{id}/photo', [\App\Http\Controllers\EmployeeCore\EmployeeFamilyRecordController::class, 'showPhoto'])->name('employees.family-records.photo');
    Route::post('/employees/{uuid}/contracts', [EmployeeController::class, 'storeContract'])->name('employees.contracts.store');
    Route::patch('/employees/{uuid}/contracts/{id}', [EmployeeContractManagerController::class, 'updateContract'])->name('employees.contracts.update');
    Route::delete('/employees/{uuid}/contracts/{id}', [EmployeeContractManagerController::class, 'destroyContract'])->name('employees.contracts.destroy');
    Route::post('/employees/{uuid}/managers', [EmployeeController::class, 'assignManager'])->name('employees.managers.store');
    Route::patch('/employees/{uuid}/managers/{id}', [EmployeeContractManagerController::class, 'updateManager'])->name('employees.managers.update');
    Route::delete('/employees/{uuid}/managers/{id}', [EmployeeContractManagerController::class, 'destroyManager'])->name('employees.managers.destroy');
    Route::post('/employees/{uuid}/references', [\App\Http\Controllers\EmployeeCore\EmployeeReferenceController::class, 'store'])->name('employees.references.store');
    Route::patch('/employees/{uuid}/references/{id}', [\App\Http\Controllers\EmployeeCore\EmployeeReferenceController::class, 'update'])->name('employees.references.update');
    Route::delete('/employees/{uuid}/references/{id}', [\App\Http\Controllers\EmployeeCore\EmployeeReferenceController::class, 'destroy'])->name('employees.references.destroy');
    Route::post('/employees/{uuid}/split-payments', [EmployeeController::class, 'storeSplitPayment'])->name('employees.split-payments.store');
    Route::post('/employees/{uuid}/custom-fields', [EmployeeController::class, 'saveCustomFields'])->name('employees.custom-fields.store');

    // Personal Documents & Signed Downloads
    Route::post('/employees/{employmentUuid}/documents', [DocumentController::class, 'store'])->name('documents.store');
    Route::post('/documents/{documentUuid}/versions', [DocumentController::class, 'uploadNewVersion'])->name('documents.versions.store');
    Route::get('/documents/versions/{versionUuid}/preview', [DocumentController::class, 'previewVersion'])->name('documents.versions.preview');
    Route::get('/documents/versions/{versionUuid}/signed-url', [DocumentController::class, 'signedUrl'])->name('documents.versions.signed-url');
    Route::get('/documents/versions/{versionUuid}/download', [DocumentController::class, 'downloadVersion'])
        ->middleware('signed')
        ->name('documents.versions.download');
    Route::patch('/documents/{documentUuid}', [DocumentController::class, 'update'])->name('documents.update');
    Route::post('/documents/{documentUuid}/verify', [DocumentController::class, 'verify'])->name('documents.verify');
    Route::delete('/documents/{documentUuid}', [DocumentController::class, 'destroy'])->name('documents.destroy');

    // International Bank Accounts
    Route::post('/employees/{employmentUuid}/bank-accounts', [BankingController::class, 'store'])->name('banking.store');
    Route::post('/bank-accounts/{accountUuid}/verify', [BankingController::class, 'verify'])->name('banking.verify');
    Route::patch('/bank-accounts/{accountUuid}', [BankingController::class, 'update'])->name('banking.update');
    Route::delete('/bank-accounts/{accountUuid}', [BankingController::class, 'destroy'])->name('banking.destroy');

    // Users, Roles & Organizational Scopes + Workflows + Custom Fields + Audit
    Route::get('/administration/users', [UserAccessController::class, 'index'])->name('administration.users.index');
    Route::post('/administration/users', [UserAccessController::class, 'storeUser'])->name('administration.users.store');
    Route::post('/administration/users/{userId}/scopes', [UserAccessController::class, 'assignScope'])->name('administration.users.scopes.store');
    Route::patch('/administration/users/{userId}/access', [UserAccessController::class, 'updateUserAccess'])->name('administration.users.access');
    Route::patch('/administration/users/{userId}/password', [UserAccessController::class, 'resetUserPassword'])->name('administration.users.password');
    Route::post('/administration/users/{userId}/toggle', [UserAccessController::class, 'toggleUserStatus'])->name('administration.users.toggle');
    Route::post('/administration/users/{userId}/reset-mfa', [UserAccessController::class, 'resetUserMfa'])->name('administration.users.reset-mfa');
    Route::post('/administration/roles', [UserAccessController::class, 'storeRole'])->name('administration.roles.store');
    Route::post('/administration/roles/{roleId}/permissions', [UserAccessController::class, 'syncRolePermissions'])->name('administration.roles.permissions');

    Route::get('/administration/config', [WorkflowAndConfigController::class, 'index'])->name('administration.config.index');
    Route::post('/administration/workflows', [WorkflowAndConfigController::class, 'storeWorkflow'])->name('administration.workflows.store');
    Route::patch('/administration/workflows/{id}', [WorkflowAndConfigController::class, 'updateWorkflow'])->name('administration.workflows.update');
    Route::delete('/administration/workflows/{id}', [WorkflowAndConfigController::class, 'destroyWorkflow'])->name('administration.workflows.destroy');
    Route::delete('/administration/delegations/{id}', [WorkflowAndConfigController::class, 'destroyDelegation'])->name('administration.delegations.destroy');
    Route::delete('/administration/custom-fields/{id}', [WorkflowAndConfigController::class, 'destroyCustomField'])->name('administration.custom-fields.destroy');
    Route::post('/administration/workflows/versions/{workflowVersionId}/steps', [WorkflowAndConfigController::class, 'addWorkflowStep'])->name('administration.workflows.steps.store');
    Route::post('/administration/custom-fields', [WorkflowAndConfigController::class, 'storeCustomField'])->name('administration.custom-fields.store');
    Route::get('/administration/audit', [AuditController::class, 'index'])->name('administration.audit.index');
    Route::get('/administration/audit/export', [AuditController::class, 'export'])->name('administration.audit.export');
    Route::delete('/administration/audit/logs', [AuditController::class, 'destroyLogs'])->name('administration.audit.logs.destroy');
    Route::post('/administration/retention-policies', [AuditController::class, 'storeRetentionPolicy'])->name('administration.retention.store');
    Route::post('/administration/privacy-controls', [AuditController::class, 'storePrivacyControl'])->name('administration.privacy.store');
    Route::post('/administration/notification-rules', [AuditController::class, 'storeNotificationRule'])->name('administration.notifications.store');
    Route::post('/administration/backups', [AuditController::class, 'triggerBackupSnapshot'])->name('administration.backups.store');
    Route::delete('/administration/notification-rules/{uuid}', [AuditController::class, 'destroyNotificationRule'])->name('administration.notifications.destroy');
    Route::delete('/administration/backups/{uuid}', [AuditController::class, 'destroyBackupSnapshot'])->name('administration.backups.destroy');

    // Site Settings + Dedicated Forms & Certificates Designer
    Route::get('/administration/settings', [SystemSettingsController::class, 'index'])->name('administration.settings.index');
    Route::post('/administration/settings/branding', [SystemSettingsController::class, 'updateBranding'])->name('administration.settings.branding');
    Route::post('/administration/settings/maintenance', [SystemSettingsController::class, 'updateMaintenance'])->name('administration.settings.maintenance');
    Route::post('/administration/settings/org-chart', [SystemSettingsController::class, 'updateOrgChart'])->name('administration.settings.org-chart');
    Route::post('/administration/settings/datetime', [SystemSettingsController::class, 'updateDateTime'])->name('administration.settings.datetime');
    Route::post('/administration/settings/currency', [SystemSettingsController::class, 'updateCurrencyRates'])->name('administration.settings.currency');
    Route::post('/administration/settings/forms/payslip', [FormsAndCertificatesController::class, 'updatePayslipTemplate'])->name('administration.settings.forms.payslip');
    Route::post('/administration/settings/forms/offer-letter', [FormsAndCertificatesController::class, 'updateOfferLetterTemplate'])->name('administration.settings.forms.offer-letter');
    Route::post('/administration/settings/onboarding-packet', [SystemSettingsController::class, 'updateOnboardingPacket'])->name('administration.settings.onboarding-packet');
    Route::post('/administration/settings/onboarding-packet/doc-types', [\App\Http\Controllers\Administration\OnboardingDocTypeMappingController::class, 'update'])->name('administration.settings.onboarding-packet.doc-types');
    Route::post('/administration/settings/email-templates', [SystemSettingsController::class, 'updateEmailTemplates'])->name('administration.settings.email-templates');
    Route::post('/administration/settings/api-clients/{uuid}/toggle', [SystemSettingsController::class, 'toggleApiClient'])->name('administration.settings.api.toggle');
    Route::post('/administration/settings/api-clients/{uuid}/test-webhook', [SystemSettingsController::class, 'testApiWebhook'])->name('administration.settings.api.test-webhook');
    Route::get('/administration/settings/api-logs/export', [SystemSettingsController::class, 'exportApiLogsCsv'])->name('administration.settings.api.export');
    Route::post('/administration/settings/modules', [SystemSettingsController::class, 'updateModulesAndPagination'])->name('administration.settings.modules');
    Route::post('/administration/settings/document-types', [DocumentTypeSettingsController::class, 'store'])->name('administration.settings.document-types.store');
    Route::patch('/administration/settings/document-types/{id}', [DocumentTypeSettingsController::class, 'update'])->name('administration.settings.document-types.update');
    Route::delete('/administration/settings/document-types/{id}', [DocumentTypeSettingsController::class, 'destroy'])->name('administration.settings.document-types.destroy');
    Route::post('/administration/settings/gender-options', [\App\Http\Controllers\Administration\GenderOptionSettingsController::class, 'store'])->name('administration.settings.gender-options.store');
    Route::patch('/administration/settings/gender-options/{id}', [\App\Http\Controllers\Administration\GenderOptionSettingsController::class, 'update'])->name('administration.settings.gender-options.update');
    Route::delete('/administration/settings/gender-options/{id}', [\App\Http\Controllers\Administration\GenderOptionSettingsController::class, 'destroy'])->name('administration.settings.gender-options.destroy');
    Route::post('/administration/settings/milestone-alerts', [\App\Http\Controllers\Administration\MilestoneAlertSettingsController::class, 'update'])->name('administration.settings.milestone-alerts.update');
    Route::post('/administration/settings/milestone-alerts/send-now', [\App\Http\Controllers\Administration\MilestoneAlertSettingsController::class, 'sendNow'])->name('administration.settings.milestone-alerts.send-now');
    Route::post('/dashboard/milestone-alerts/dismiss', [\App\Http\Controllers\Administration\MilestoneAlertSettingsController::class, 'dismissDashboardPopup'])->name('dashboard.milestone-alerts.dismiss');
    Route::post('/administration/settings/command-dashboard', [\App\Http\Controllers\Administration\DashboardSettingsController::class, 'updateSettings'])->name('administration.settings.command-dashboard.update');
    Route::post('/administration/settings/command-dashboard/world-clocks', [\App\Http\Controllers\Administration\DashboardSettingsController::class, 'storeWorldClock'])->name('administration.settings.command-dashboard.world-clocks.store');
    Route::patch('/administration/settings/command-dashboard/world-clocks/{code}', [\App\Http\Controllers\Administration\DashboardSettingsController::class, 'updateWorldClock'])->name('administration.settings.command-dashboard.world-clocks.update');
    Route::delete('/administration/settings/command-dashboard/world-clocks/{code}', [\App\Http\Controllers\Administration\DashboardSettingsController::class, 'destroyWorldClock'])->name('administration.settings.command-dashboard.world-clocks.destroy');
    Route::post('/administration/settings/command-dashboard/quick-actions/reset', [\App\Http\Controllers\Administration\DashboardSettingsController::class, 'resetQuickActions'])->name('administration.settings.command-dashboard.quick-actions.reset');
    Route::post('/administration/settings/command-dashboard/quick-actions', [\App\Http\Controllers\Administration\DashboardSettingsController::class, 'storeQuickAction'])->name('administration.settings.command-dashboard.quick-actions.store');
    Route::patch('/administration/settings/command-dashboard/quick-actions/{code}', [\App\Http\Controllers\Administration\DashboardSettingsController::class, 'updateQuickAction'])->name('administration.settings.command-dashboard.quick-actions.update');
    Route::delete('/administration/settings/command-dashboard/quick-actions/{code}', [\App\Http\Controllers\Administration\DashboardSettingsController::class, 'destroyQuickAction'])->name('administration.settings.command-dashboard.quick-actions.destroy');
    Route::post('/administration/settings/smtp', [SystemSettingsController::class, 'updateSmtp'])->name('administration.settings.smtp');
    Route::post('/administration/settings/smtp/test', [SystemSettingsController::class, 'sendTestEmail'])->name('administration.settings.smtp.test');
    Route::post('/administration/settings/api-clients', [SystemSettingsController::class, 'storeApiClient'])->name('administration.settings.api.store');
    Route::delete('/administration/settings/api-clients/{uuid}', [SystemSettingsController::class, 'deleteApiClient'])->name('administration.settings.api.delete');
    Route::post('/administration/settings/sso', [SystemSettingsController::class, 'storeSsoProvider'])->name('administration.settings.sso.store');
    Route::delete('/administration/settings/sso/{uuid}', [SystemSettingsController::class, 'deleteSsoProvider'])->name('administration.settings.sso.delete');
    Route::post('/administration/settings/sso/ess-password-policy', [\App\Http\Controllers\Administration\EssPasswordPolicyController::class, 'update'])->name('administration.settings.sso.ess-password-policy');

    // Demo / Test Employee Sandbox (Global Super Admin Only)
    Route::post('/administration/settings/demo-sandbox/policy', [\App\Http\Controllers\Administration\DemoEmployeeSandboxController::class, 'updatePolicy'])->name('administration.settings.demo-sandbox.policy');
    Route::post('/administration/settings/demo-sandbox/employees', [\App\Http\Controllers\Administration\DemoEmployeeSandboxController::class, 'store'])->name('administration.settings.demo-sandbox.store');
    Route::delete('/administration/settings/demo-sandbox/employees/{uuid}', [\App\Http\Controllers\Administration\DemoEmployeeSandboxController::class, 'destroy'])->name('administration.settings.demo-sandbox.destroy');
    Route::post('/administration/settings/demo-sandbox/destroy-all', [\App\Http\Controllers\Administration\DemoEmployeeSandboxController::class, 'destroyAll'])->name('administration.settings.demo-sandbox.destroy-all');

    // Dedicated Backup & Recovery Routes
    Route::post('/administration/settings/backups', [BackupController::class, 'store'])->name('administration.settings.backups.store');
    Route::post('/administration/settings/backups/upload-restore', [BackupController::class, 'uploadRestore'])->name('administration.settings.backups.upload-restore');
    Route::post('/administration/settings/backups/upload-chunk', [BackupController::class, 'uploadChunk'])->name('administration.settings.backups.upload-chunk');
    Route::post('/administration/settings/backups/finalize-chunked-restore', [BackupController::class, 'finalizeChunkedRestore'])->name('administration.settings.backups.finalize-chunked-restore');
    Route::post('/administration/settings/backups/schedule', [BackupController::class, 'updateSchedule'])->name('administration.settings.backups.schedule');
    Route::post('/administration/settings/server-limits', [\App\Http\Controllers\Administration\ServerRuntimeSettingsController::class, 'update'])->name('administration.settings.server-limits.update');
    Route::post('/administration/settings/family-records/rules', [\App\Http\Controllers\Administration\FamilySettingsController::class, 'updateRules'])->name('administration.settings.family-records.rules');
    Route::post('/administration/settings/family-records/id-types', [\App\Http\Controllers\Administration\FamilySettingsController::class, 'storeIdentifierType'])->name('administration.settings.family-records.id-types.store');
    Route::patch('/administration/settings/family-records/id-types/{code}', [\App\Http\Controllers\Administration\FamilySettingsController::class, 'updateIdentifierType'])->name('administration.settings.family-records.id-types.update');
    Route::delete('/administration/settings/family-records/id-types/{code}', [\App\Http\Controllers\Administration\FamilySettingsController::class, 'destroyIdentifierType'])->name('administration.settings.family-records.id-types.destroy');
    Route::post('/administration/settings/family-records/relationships', [\App\Http\Controllers\Administration\FamilySettingsController::class, 'storeRelationship'])->name('administration.settings.family-records.relationships.store');
    Route::patch('/administration/settings/family-records/relationships/{id}', [\App\Http\Controllers\Administration\FamilySettingsController::class, 'updateRelationship'])->name('administration.settings.family-records.relationships.update');
    Route::delete('/administration/settings/family-records/relationships/{id}', [\App\Http\Controllers\Administration\FamilySettingsController::class, 'destroyRelationship'])->name('administration.settings.family-records.relationships.destroy');
    Route::post('/administration/settings/reference-types/rules', [\App\Http\Controllers\Administration\ReferenceSettingsController::class, 'updateRules'])->name('administration.settings.reference-types.rules');
    Route::post('/administration/settings/reference-types', [\App\Http\Controllers\Administration\ReferenceSettingsController::class, 'storeType'])->name('administration.settings.reference-types.store');
    Route::patch('/administration/settings/reference-types/{code}', [\App\Http\Controllers\Administration\ReferenceSettingsController::class, 'updateType'])->name('administration.settings.reference-types.update');
    Route::delete('/administration/settings/reference-types/{code}', [\App\Http\Controllers\Administration\ReferenceSettingsController::class, 'destroyType'])->name('administration.settings.reference-types.destroy');
    Route::get('/administration/settings/backups/{uuid}/download', [BackupController::class, 'download'])->name('administration.settings.backups.download');
    Route::post('/administration/settings/backups/{uuid}/restore', [BackupController::class, 'restore'])->name('administration.settings.backups.restore');
    Route::delete('/administration/settings/backups/{uuid}', [BackupController::class, 'destroy'])->name('administration.settings.backups.delete');

    // Leave, Holidays, Shifts & Attendance
    Route::get('/leave-attendance', [LeaveAndAttendanceController::class, 'index'])->name('leave-attendance.index');
    Route::post('/leave-attendance/holidays', [LeaveAndAttendanceController::class, 'storeHoliday'])->name('leave.holidays.store');
    Route::post('/leave-attendance/shifts', [LeaveAndAttendanceController::class, 'storeShift'])->name('attendance.shifts.store');
    Route::delete('/leave-attendance/shifts/{id}', [LeaveAndAttendanceController::class, 'destroyShift'])->name('attendance.shifts.destroy');
    Route::delete('/leave-attendance/holidays/{id}', [LeaveAndAttendanceController::class, 'destroyHoliday'])->name('leave.holidays.destroy');
    Route::post('/leave-attendance/shift-assignments', [LeaveAndAttendanceController::class, 'assignShift'])->name('attendance.shifts.assign');
    Route::post('/leave-attendance/corrections', [LeaveAndAttendanceController::class, 'storeCorrection'])->name('attendance.corrections.store');
    Route::post('/leave-attendance/corrections/{uuid}/decide', [LeaveAndAttendanceController::class, 'decideCorrection'])->name('attendance.corrections.decide');
    Route::post('/leave-attendance/carry-forward', [LeaveAndAttendanceController::class, 'carryForwardLeave'])->name('leave.carry-forward.store');
    Route::post('/leave-attendance/encashments', [LeaveAndAttendanceController::class, 'encashLeave'])->name('leave.encashments.store');
    Route::post('/leave-attendance/overtime', [LeaveAndAttendanceController::class, 'storeOvertime'])->name('attendance.overtime.store');
    Route::post('/leave-attendance/overtime/{uuid}/decide', [LeaveAndAttendanceController::class, 'decideOvertime'])->name('attendance.overtime.decide');
    Route::post('/leave-attendance/policies', [LeaveAndAttendanceController::class, 'storePolicyAndAllocate'])->name('leave.policies.store');
    Route::post('/leave-attendance/requests', [LeaveAndAttendanceController::class, 'submitLeave'])->name('leave.requests.store');
    Route::post('/leave-attendance/requests/{uuid}/decide', [LeaveAndAttendanceController::class, 'decideLeave'])->name('leave.requests.decide');
    Route::post('/leave-attendance/clock', [LeaveAndAttendanceController::class, 'clockPunch'])->name('attendance.clock');
    Route::post('/leave-attendance/timesheets', [LeaveAndAttendanceController::class, 'storeTimesheet'])->name('attendance.timesheets.store');
    Route::post('/leave-attendance/timesheets/{uuid}/approve', [LeaveAndAttendanceController::class, 'approveTimesheet'])->name('attendance.timesheets.approve');

    // Compensation, Adjustments, Payment Batches, Multi-Country Payroll & Payslip PDF/Email
    Route::get('/payroll', [PayrollController::class, 'index'])->name('payroll.index');
    Route::post('/payroll/compensations', [PayrollController::class, 'storeCompensation'])->name('payroll.compensations.store');
    Route::post('/payroll/components', [PayrollController::class, 'storeSalaryComponent'])->name('payroll.components.store');
    Route::post('/payroll/adjustments', [PayrollController::class, 'storeAdjustment'])->name('payroll.adjustments.store');
    Route::post('/payroll/runs', [PayrollController::class, 'storePeriodAndRun'])->name('payroll.runs.store');
    Route::post('/payroll/runs/{uuid}/approve', [PayrollController::class, 'approveRun'])->name('payroll.runs.approve');
    Route::get('/payroll/runs/{uuid}/export', [PayrollController::class, 'exportRunCsv'])->name('payroll.runs.export');
    Route::post('/payroll/payslips/generate', [PayrollController::class, 'generateIndividualPayslips'])->name('payroll.payslips.generate');
    Route::post('/payroll/payslips/bulk-email', [PayrollController::class, 'bulkEmailPayslips'])->name('payroll.payslips.bulk-email');
    Route::post('/payroll/payslips/bulk-destroy', [PayrollController::class, 'bulkDestroyPayslips'])->name('payroll.payslips.bulk-destroy');
    Route::get('/payroll/payslips/{uuid}', [PayrollController::class, 'showPayslip'])->name('payroll.payslips.show');
    Route::get('/payroll/payslips/{uuid}/pdf', [PayrollController::class, 'downloadPayslipPdf'])->name('payroll.payslips.pdf');
    Route::post('/payroll/payslips/{uuid}/email', [PayrollController::class, 'emailSinglePayslip'])->name('payroll.payslips.email');
    Route::delete('/payroll/payslips/{uuid}', [PayrollController::class, 'destroyPayslip'])->name('payroll.payslips.destroy');

    // Recruitment (ATS), Offer Letter 4-Page PDF/E-Sign/Email, Interviews, Onboarding & Offboarding
    Route::get('/recruitment', [RecruitmentAndLifecycleController::class, 'index'])->name('recruitment.index');
    Route::post('/recruitment/openings', [RecruitmentAndLifecycleController::class, 'storeOpening'])->name('recruitment.openings.store');
    Route::delete('/recruitment/openings/{id}', [RecruitmentAndLifecycleController::class, 'destroyOpening'])->name('recruitment.openings.destroy');
    Route::post('/recruitment/applications', [RecruitmentAndLifecycleController::class, 'storeApplication'])->name('recruitment.applications.store');
    Route::post('/recruitment/applications/{uuid}/stage', [RecruitmentAndLifecycleController::class, 'advanceStage'])->name('recruitment.applications.stage');
    Route::post('/recruitment/interviews', [RecruitmentAndLifecycleController::class, 'scheduleInterview'])->name('recruitment.interviews.store');
    Route::post('/recruitment/offers', [RecruitmentAndLifecycleController::class, 'extendOffer'])->name('recruitment.offers.store');
    Route::post('/recruitment/offers/{offerUuid}/hire', [RecruitmentAndLifecycleController::class, 'hireFromOffer'])->name('recruitment.offers.hire');
    Route::post('/recruitment/offer-letters', [OfferLetterController::class, 'store'])->name('recruitment.offer-letters.store');
    Route::get('/recruitment/offer-letters/{uuid}/pdf', [OfferLetterController::class, 'downloadPdf'])->name('recruitment.offer-letters.pdf');
    Route::post('/recruitment/offer-letters/{uuid}/email', [OfferLetterController::class, 'email'])->name('recruitment.offer-letters.email');
    Route::delete('/recruitment/offer-letters/{uuid}', [OfferLetterController::class, 'destroy'])->name('recruitment.offer-letters.destroy');
    Route::post('/recruitment/onboarding-intakes/{uuid}/approve', [OfferOnboardingIntakeController::class, 'approve'])->name('recruitment.onboarding-intakes.approve');
    Route::post('/recruitment/onboarding-intakes/{uuid}/request-changes', [OfferOnboardingIntakeController::class, 'requestChanges'])->name('recruitment.onboarding-intakes.request-changes');
    Route::get('/recruitment/onboarding-intakes/files/{fileUuid}/download', [OfferOnboardingIntakeController::class, 'downloadFile'])->name('recruitment.onboarding-intakes.files.download');
    Route::get('/recruitment/onboarding-intakes/files/{fileUuid}/preview', [OfferOnboardingIntakeController::class, 'previewFile'])->name('recruitment.onboarding-intakes.files.preview');
    Route::post('/recruitment/onboarding-tasks/{taskAssignmentId}/complete', [RecruitmentAndLifecycleController::class, 'completeOnboardingTask'])->name('recruitment.onboarding.complete');
    Route::post('/recruitment/exit-clearances/{clearanceId}/clear', [RecruitmentAndLifecycleController::class, 'clearExitItem'])->name('recruitment.clearances.clear');
    Route::post('/recruitment/offboardings/{offboardingUuid}/settlement', [RecruitmentAndLifecycleController::class, 'calculateSettlement'])->name('recruitment.settlements.store');
    Route::post('/recruitment/candidates/{candidateId}/cv', [RecruitmentAndLifecycleController::class, 'uploadCandidateCv'])->name('recruitment.candidates.cv');
    Route::get('/recruitment/candidates/{candidateId}/cv', [RecruitmentAndLifecycleController::class, 'downloadCandidateCv'])->name('recruitment.candidates.cv.download');
    Route::post('/recruitment/terminations', [RecruitmentAndLifecycleController::class, 'initiateTermination'])->name('recruitment.terminations.store');
    Route::post('/recruitment/equipment', [RecruitmentAndLifecycleController::class, 'assignEquipment'])->name('recruitment.equipment.store');
    Route::post('/recruitment/resignations', [RecruitmentAndLifecycleController::class, 'storeResignation'])->name('recruitment.resignations.store');
    Route::post('/recruitment/resignations/{uuid}/accept', [RecruitmentAndLifecycleController::class, 'acceptResignation'])->name('recruitment.resignations.accept');
    Route::post('/recruitment/offboardings/{offboardingUuid}/exit-interview', [RecruitmentAndLifecycleController::class, 'storeExitInterview'])->name('recruitment.exit-interview.store');

    // Performance Appraisals, Training Courses/Sessions/Certifications & Multi-Item Receipt Expenses
    Route::get('/talent-expenses', [TalentAndExpensesController::class, 'index'])->name('talent-expenses.index');
    Route::post('/talent-expenses/review-cycles', [TalentAndExpensesController::class, 'storeReviewCycle'])->name('talent-expenses.cycles.store');
    Route::post('/talent-expenses/reviews/{uuid}/rate', [TalentAndExpensesController::class, 'submitReviewRating'])->name('talent-expenses.reviews.rate');
    Route::post('/talent-expenses/goals', [TalentAndExpensesController::class, 'storeGoal'])->name('talent-expenses.goals.store');
    Route::post('/talent-expenses/courses', [TalentAndExpensesController::class, 'storeCourseAndSession'])->name('talent-expenses.courses.store');
    Route::patch('/talent-expenses/courses/{id}', [TalentAndExpensesController::class, 'updateCourse'])->name('talent-expenses.courses.update');
    Route::delete('/talent-expenses/courses/{id}', [TalentAndExpensesController::class, 'destroyCourse'])->name('talent-expenses.courses.destroy');
    Route::delete('/talent-expenses/goals/{id}', [TalentAndExpensesController::class, 'destroyGoal'])->name('talent-expenses.goals.destroy');
    Route::delete('/talent-expenses/pips/{uuid}', [TalentAndExpensesController::class, 'destroyPip'])->name('talent-expenses.pips.destroy');
    Route::delete('/talent-expenses/development-plans/{uuid}', [TalentAndExpensesController::class, 'destroyDevelopmentPlan'])->name('talent-expenses.dev-plans.destroy');
    Route::delete('/talent-expenses/skills/{id}', [TalentAndExpensesController::class, 'destroySkill'])->name('talent-expenses.skills.destroy');
    Route::delete('/talent-expenses/certifications/{id}', [TalentAndExpensesController::class, 'destroyCertification'])->name('talent-expenses.certifications.destroy');
    Route::post('/talent-expenses/enrollments', [TalentAndExpensesController::class, 'enrollTraining'])->name('talent-expenses.enrollments.store');
    Route::post('/talent-expenses/certifications', [TalentAndExpensesController::class, 'storeCertification'])->name('talent-expenses.certifications.store');
    Route::post('/talent-expenses/pips', [TalentAndExpensesController::class, 'storePip'])->name('talent-expenses.pips.store');
    Route::post('/talent-expenses/development-plans', [TalentAndExpensesController::class, 'storeDevelopmentPlan'])->name('talent-expenses.dev-plans.store');
    Route::post('/talent-expenses/skills', [TalentAndExpensesController::class, 'storeSkill'])->name('talent-expenses.skills.store');
    Route::post('/talent-expenses/claims', [TalentAndExpensesController::class, 'storeExpenseClaim'])->name('talent-expenses.claims.store');
    Route::post('/talent-expenses/claims/{uuid}/manager-approve', [TalentAndExpensesController::class, 'managerApproveClaim'])->name('talent-expenses.claims.manager-approve');
    Route::post('/talent-expenses/claims/{uuid}/approve', [TalentAndExpensesController::class, 'approveExpenseClaim'])->name('talent-expenses.claims.approve');

    // Reporting & Analytics
    Route::get('/reports', [ReportingController::class, 'index'])->name('reports.index');
    Route::get('/reports/export/{dataset}', [ReportingController::class, 'export'])->name('reports.export');
    Route::get('/reports/export-excel/{dataset}', [ReportingController::class, 'exportExcel'])->name('reports.export.excel');
    Route::delete('/reports/templates/{id}', [ReportingController::class, 'deleteTemplate'])->name('reports.templates.delete');
    Route::post('/reports/templates', [ReportingController::class, 'storeTemplate'])->name('reports.templates.store');
});
