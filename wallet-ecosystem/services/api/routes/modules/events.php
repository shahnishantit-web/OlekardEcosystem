<?php

declare(strict_types=1);

use App\Modules\Events\Infrastructure\Http\Controllers\ComplimentaryApprovalController;
use App\Modules\Events\Infrastructure\Http\Controllers\CustomerEventCatalogueController;
use App\Modules\Events\Infrastructure\Http\Controllers\EventAdmissionController;
use App\Modules\Events\Infrastructure\Http\Controllers\EventAssignmentController;
use App\Modules\Events\Infrastructure\Http\Controllers\EventAuthoringController;
use App\Modules\Events\Infrastructure\Http\Controllers\EventCancellationController;
use App\Modules\Events\Infrastructure\Http\Controllers\EventCurrencyController;
use App\Modules\Events\Infrastructure\Http\Controllers\EventInventoryHoldController;
use App\Modules\Events\Infrastructure\Http\Controllers\EventOrderController;
use App\Modules\Events\Infrastructure\Http\Controllers\EventPocSettlementController;
use App\Modules\Events\Infrastructure\Http\Controllers\EventReportController;
use App\Modules\Events\Infrastructure\Http\Controllers\EventSponsorController;
use App\Modules\Events\Infrastructure\Http\Controllers\EventOrganisationController;
use App\Modules\Events\Infrastructure\Http\Controllers\FreeEventRegistrationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/events')->middleware(['identity.auth'])->group(static function (): void {
    Route::get('organisation-management', [EventOrganisationController::class, 'index'])->middleware('identity.admin-account');
    Route::get('organisation-management/staff-candidates', [EventOrganisationController::class, 'candidates'])->middleware('identity.admin-account');
    Route::get('organisation-management/{id}/staff', [EventOrganisationController::class, 'staff'])->middleware('identity.admin-account');
    Route::get('customer/catalogue', [CustomerEventCatalogueController::class, 'index']);
    Route::get('customer/invitations', [CustomerEventCatalogueController::class, 'invitations']);
    Route::get('sponsor-reports', [EventSponsorController::class, 'assignedReports']);
    Route::get('my-gate-assignments', [EventAdmissionController::class, 'myGateAssignments']);
    Route::get('organisations', [EventAuthoringController::class, 'organisations'])->middleware('identity.admin-account');
    Route::get('organisations/{organisationId}/drafts', [EventAuthoringController::class, 'index'])->middleware('identity.admin-account');
    Route::get('organisations/{organisationId}/members', [EventAssignmentController::class, 'organisationMembers'])->middleware('identity.admin-account');
    Route::get('team-role-options', [EventAssignmentController::class, 'teamRoleOptions'])->middleware('identity.admin-account');
    Route::get('organisations/{organisationId}/team-roles', [EventAssignmentController::class, 'teamRoles'])->middleware('identity.admin-account');
    Route::get('organisations/{organisationId}/sponsors', [EventSponsorController::class, 'index'])->middleware('identity.admin-account');
    Route::get('organisations/{organisationId}/sponsor-report-viewers', [EventSponsorController::class, 'reportViewers'])->middleware('identity.admin-account');
    Route::get('{eventId}/sponsor-report', [EventSponsorController::class, 'report'])->middleware('identity.admin-account');
    Route::get('{eventId}/sponsor-report.csv', [EventSponsorController::class, 'exportReport'])->middleware('identity.admin-account');
    Route::get('{eventId}/sponsors', [EventSponsorController::class, 'eventSponsors'])->middleware('identity.admin-account');
    Route::get('{eventId}/report', [EventReportController::class, 'show'])->middleware('identity.admin-account');
    Route::get('{eventId}/report.csv', [EventReportController::class, 'export'])->middleware('identity.admin-account');
    Route::get('{eventId}/poc-settlements', [EventPocSettlementController::class, 'index'])->middleware('identity.admin-account');
    Route::get('{eventId}/poc-refunds', [EventPocSettlementController::class, 'refunds'])->middleware('identity.admin-account');
    Route::get('{eventId}/poc-event-end', [EventPocSettlementController::class, 'eventEnd'])->middleware('identity.admin-account');
    Route::get('{eventId}/invitation-customers', [EventAssignmentController::class, 'invitationCustomers'])->middleware('identity.admin-account');
    Route::get('tickets', [EventAdmissionController::class, 'tickets']);
    Route::get('tickets/{ticketId}', [EventAdmissionController::class, 'ticket']);
    Route::post('tickets/{ticketId}/replace-credential', [EventAdmissionController::class, 'replaceCredential'])
        ->middleware('idempotency:require-identity');
    Route::post('{eventId}/gates/{gateId}/validate', [EventAdmissionController::class, 'validate']);
    Route::get('{eventId}/attendance', [EventAdmissionController::class, 'attendance']);
    Route::get('{eventId}/cancellation-requests', [EventCancellationController::class, 'requests'])->middleware('identity.admin-account');
    Route::get('{eventId}/complimentary-approvals', [ComplimentaryApprovalController::class, 'index'])->middleware('identity.admin-account');
    Route::get('{eventId}', [EventAuthoringController::class, 'show'])->middleware('identity.admin-account');
    Route::get('{eventId}/review-history', [EventAuthoringController::class, 'reviewHistory'])->middleware('identity.admin-account');
    Route::get('{eventId}/gates', [EventAssignmentController::class, 'indexGates'])->middleware('identity.admin-account');
    Route::get('{eventId}/gate-attendants', [EventAssignmentController::class, 'gateAttendants'])->middleware('identity.admin-account');
    Route::get('organisations/{organisationId}/assignments/issued-by/{issuerActorId}', [EventAssignmentController::class, 'issuedBy'])->middleware('identity.admin-account');
});

Route::prefix('v1/events')->middleware(['identity.auth', 'idempotency:require-identity'])->group(static function (): void {
    Route::post('organisation-management', [EventOrganisationController::class, 'store'])->middleware('identity.admin-account');
    Route::post('organisation-management/{id}/review', [EventOrganisationController::class, 'review'])->middleware('identity.admin-account');
    Route::post('organisation-management/{id}/approve', [EventOrganisationController::class, 'approve'])->middleware('identity.admin-account');
    Route::post('organisation-management/{id}/staff', [EventOrganisationController::class, 'assignStaff'])->middleware('identity.admin-account');
    Route::post('organisation-management/{id}/staff/{userId}/gate-attendant-role', [EventOrganisationController::class, 'grantGateAttendantRole'])->middleware('identity.admin-account');
    Route::delete('organisation-management/staff/{affiliationId}', [EventOrganisationController::class, 'revokeStaff'])->middleware('identity.admin-account');
    Route::post('{eventId}/inventory-holds', [EventInventoryHoldController::class, 'store']);
    Route::post('{eventId}/free-registrations', [FreeEventRegistrationController::class, 'register']);
    Route::post('customer/invitations/{invitationId}/accept', [FreeEventRegistrationController::class, 'acceptCustomerInvitation']);
    Route::post('{eventId}/invitations', [FreeEventRegistrationController::class, 'createInvitation']);
    Route::delete('invitations/{invitationId}', [FreeEventRegistrationController::class, 'revokeInvitation']);
    Route::post('{eventId}/quotes', [EventOrderController::class, 'quote']);
    Route::post('{eventId}/orders', [EventOrderController::class, 'create']);
    Route::post('orders/{orderId}/payment-intent', [EventOrderController::class, 'paymentIntent']);
    Route::post('organisations/{organisationId}/drafts', [EventAuthoringController::class, 'store'])->middleware('identity.admin-account');
    Route::post('organisations/{organisationId}/sponsors', [EventSponsorController::class, 'store'])->middleware('identity.admin-account');
    Route::patch('organisations/{organisationId}/sponsors/{sponsorId}', [EventSponsorController::class, 'update'])
        ->middleware(['idempotency:require-identity', 'identity.admin-account']);
    Route::post('{eventId}/sponsors', [EventSponsorController::class, 'link'])->middleware('identity.admin-account');
    Route::delete('{eventId}/sponsors/{sponsorId}', [EventSponsorController::class, 'unlink'])
        ->middleware(['idempotency:require-identity', 'identity.admin-account']);
    Route::post('{eventId}/poc-settlements', [EventPocSettlementController::class, 'request'])->middleware('identity.admin-account');
    Route::post('{eventId}/poc-simulate-end', [EventPocSettlementController::class, 'simulateEventEnd'])->middleware('identity.admin-account');
    Route::post('poc-settlements/{settlementId}/approve', [EventPocSettlementController::class, 'approve'])->middleware('identity.admin-account');
    Route::put('{eventId}', [EventAuthoringController::class, 'update'])->middleware('identity.admin-account');
    Route::post('{eventId}/submit-review', [EventAuthoringController::class, 'submit'])->middleware('identity.admin-account');
    Route::post('{eventId}/forward-for-approval', [EventAuthoringController::class, 'forwardForApproval'])->middleware('identity.admin-account');
    Route::post('{eventId}/cancellation-requests', [EventCancellationController::class, 'request']);
    Route::post('{eventId}/cancellation-requests/{requestId}/approve', [EventCancellationController::class, 'approve'])->middleware('identity.admin-account');
    Route::post('{eventId}/cancellation-requests/{requestId}/reject', [EventCancellationController::class, 'reject'])->middleware('identity.admin-account');
    Route::post('{eventId}/complimentary-approval-requests', [ComplimentaryApprovalController::class, 'request'])->middleware('identity.admin-account');
    Route::post('{eventId}/complimentary-approvals/{approvalId}/approve', [ComplimentaryApprovalController::class, 'approve'])->middleware('identity.admin-account');
    Route::delete('{eventId}/complimentary-approvals/{approvalId}', [ComplimentaryApprovalController::class, 'revoke'])->middleware('identity.admin-account');
    Route::post('{eventId}/approve-prices', [EventAuthoringController::class, 'approvePrices'])->middleware('identity.admin-account');
    Route::post('{eventId}/approve-review', [EventAuthoringController::class, 'approveReview'])->middleware('identity.admin-account');
    Route::post('{eventId}/publish', [EventAuthoringController::class, 'publish'])->middleware('identity.admin-account');
    Route::post('{eventId}/resume-sales', [EventAuthoringController::class, 'resumeSales'])->middleware('identity.admin-account');
    Route::post('{eventId}/reject', [EventAuthoringController::class, 'reject'])->middleware('identity.admin-account');
    Route::post('{eventId}/gates', [EventAssignmentController::class, 'storeGate'])->middleware('identity.admin-account');
    Route::post('{eventId}/currency-assignment', [EventCurrencyController::class, 'assign'])->middleware('identity.admin-account');
    Route::post('gates/{gateId}/validation-assignments', [EventAssignmentController::class, 'storeGateValidationAssignment'])->middleware('identity.admin-account');
    Route::post('organisations/{organisationId}/assignments', [EventAssignmentController::class, 'storeOrganisation'])->middleware('identity.admin-account');
    Route::post('organisations/{organisationId}/staff/{userId}/roles', [EventAssignmentController::class, 'assignTeamRole'])->middleware('identity.admin-account');
    Route::delete('organisations/{organisationId}/team-roles/{assignmentId}', [EventAssignmentController::class, 'revokeTeamRole'])->middleware('identity.admin-account');
    Route::post('{eventId}/assignments', [EventAssignmentController::class, 'storeEvent'])->middleware('identity.admin-account');
    Route::delete('assignments/{assignmentId}', [EventAssignmentController::class, 'revoke'])->middleware('identity.admin-account');
    Route::post('organisations/{organisationId}/assignment-administrators', [EventAssignmentController::class, 'delegateAdministrator'])->middleware('identity.admin-account');
    Route::delete('assignment-administrators/{administratorId}', [EventAssignmentController::class, 'revokeAdministrator'])->middleware('identity.admin-account');
});

Route::prefix('v1/events')->middleware(['identity.auth'])->group(static function (): void {
    Route::get('orders/{orderId}', [EventOrderController::class, 'show']);
});
