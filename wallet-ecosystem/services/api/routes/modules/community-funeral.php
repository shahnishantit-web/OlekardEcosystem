<?php

declare(strict_types=1);

use App\Modules\CommunityFuneral\Http\Controllers\FuneralAssistanceController;
use App\Modules\CommunityFuneral\Http\Controllers\FuneralOrganisationController;
use App\Modules\CommunityFuneral\Http\Middleware\FuneralReadinessGate;
use Illuminate\Support\Facades\Route;

Route::get('api/v1/community/funeral/readiness', [FuneralAssistanceController::class, 'readiness'])
    ->middleware('identity.auth');

// Community Support has its own organisation registry, permissions and staff membership tables.
Route::prefix('api/v1/community/funeral/organisation-registry')->middleware(['identity.auth', 'identity.admin-account'])->group(function (): void {
    Route::get('/', [FuneralOrganisationController::class, 'index']);
    Route::post('/', [FuneralOrganisationController::class, 'store'])
        ->middleware(['identity.require-permission:community.funeral.organisation.request', 'idempotency:require-identity']);
    Route::post('/{id}/review', [FuneralOrganisationController::class, 'review'])->whereUuid('id')
        ->middleware(['identity.require-permission:community.funeral.organisation.review', 'idempotency:require-identity']);
    Route::post('/{id}/approve', [FuneralOrganisationController::class, 'approve'])->whereUuid('id')
        ->middleware(['identity.require-permission:community.funeral.organisation.approve', 'idempotency:require-identity']);
    Route::get('/{id}/members', [FuneralOrganisationController::class, 'members'])->whereUuid('id');
    Route::get('/staff-candidates', [FuneralOrganisationController::class, 'candidates'])
        ->middleware('identity.require-permission:community.funeral.organisation.staff.manage');
    Route::post('/{id}/members', [FuneralOrganisationController::class, 'requestMembership'])->whereUuid('id')
        ->middleware(['identity.require-permission:community.funeral.organisation.staff.manage', 'idempotency:require-identity']);
    Route::post('/members/{id}/review', [FuneralOrganisationController::class, 'reviewMembership'])->whereUuid('id')
        ->middleware(['identity.require-permission:community.funeral.organisation.review', 'idempotency:require-identity']);
    Route::post('/members/{id}/revoke', [FuneralOrganisationController::class, 'revokeMembership'])->whereUuid('id')
        ->middleware(['identity.require-permission:community.funeral.organisation.staff.manage', 'idempotency:require-identity']);
});

Route::post('api/v1/community/funeral/admin/users/{userId}/address/verify', [FuneralAssistanceController::class, 'verifyCustomerAddress'])
    ->middleware(['identity.auth','identity.admin-account','identity.require-permission:community.funeral.manage','idempotency:require-identity']);

Route::prefix('api/v1/community/funeral')->middleware(['identity.auth', FuneralReadinessGate::class])->group(function (): void {
    Route::get('/cases', [FuneralAssistanceController::class, 'publicCases'])->middleware('identity.require-actor-type:customer');
    Route::get('/cases/{caseId}', [FuneralAssistanceController::class, 'publicCase'])->middleware('identity.require-actor-type:customer');
    Route::get('/my/cases', [FuneralAssistanceController::class, 'myCases'])->middleware('identity.require-actor-type:customer');
    Route::get('/agent/my-cases', [FuneralAssistanceController::class, 'operatorCases'])->middleware('identity.require-actor-type:agent');
    Route::get('/agent/communities', [FuneralAssistanceController::class, 'communities'])->middleware('identity.require-actor-type:agent');
    Route::get('/agent/communities/{communityId}/customer-candidates', [FuneralAssistanceController::class, 'agentCaseCustomerCandidates'])->middleware('identity.require-actor-type:agent');
    Route::patch('/cases/{caseId}/resubmit', [FuneralAssistanceController::class, 'resubmitCase'])->middleware('idempotency:require-identity');
    Route::get('/my/location-eligibility', [FuneralAssistanceController::class, 'myLocationEligibility'])->middleware('identity.require-actor-type:customer');
    Route::get('/my/eligible-communities', [FuneralAssistanceController::class, 'eligibleCommunities'])->middleware('identity.require-actor-type:customer');
    Route::get('/my/case-contributions', [FuneralAssistanceController::class, 'myCaseContributions'])->middleware('identity.require-actor-type:customer');
    Route::post('/cases/{caseId}/contributions', [FuneralAssistanceController::class, 'contributeToCase'])->middleware(['identity.require-actor-type:customer','idempotency:require-identity']);
    Route::post('/cases/customer', [FuneralAssistanceController::class, 'createCase'])->middleware(['identity.require-actor-type:customer','idempotency:require-identity']);
    Route::post('/cases/admin', [FuneralAssistanceController::class, 'createCase'])
        ->middleware(['identity.admin-account','identity.require-permission:community.funeral.manage','idempotency:require-identity']);
    Route::post('/cases/agent', [FuneralAssistanceController::class, 'createCase'])
        ->middleware(['identity.require-actor-type:agent','identity.require-permission:community.funeral.manage','idempotency:require-identity']);
    Route::get('/communities/{communityId}/cases', [FuneralAssistanceController::class, 'communityCases'])
        ->middleware(['identity.admin-account','identity.require-permission:community.funeral.manage']);
    Route::get('/communities/{communityId}/review-cases', [FuneralAssistanceController::class, 'communityCases'])
        ->middleware(['identity.admin-account','identity.require-permission:community.funeral.review']);
    Route::get('/communities/{communityId}/customer-candidates', [FuneralAssistanceController::class, 'caseCustomerCandidates'])
        ->middleware(['identity.admin-account','identity.require-permission:community.funeral.manage']);
    Route::post('/cases/{caseId}/decisions/{action}', [FuneralAssistanceController::class, 'decideCase'])
        ->whereIn('action', ['forward','approve','return','reject','publish','close'])
        ->middleware(['identity.admin-account','identity.require-permission:community.funeral.review','idempotency:require-identity']);
    Route::post('/cases/{caseId}/complete', [FuneralAssistanceController::class, 'completeCase'])
        ->middleware(['identity.admin-account','identity.require-permission:community.funeral.payout.approve','idempotency:require-identity']);
    Route::post('/cases/{caseId}/payout-recipient/approve', [FuneralAssistanceController::class, 'approveCasePayoutRecipient'])
        ->middleware(['identity.admin-account','identity.require-permission:community.funeral.review','idempotency:require-identity']);
    Route::post('/cases/{caseId}/payout/reconcile', [FuneralAssistanceController::class, 'reconcileCasePayout'])
        ->middleware(['identity.admin-account','identity.require-permission:community.funeral.payout.request','idempotency:require-identity']);
    Route::post('/cases/{caseId}/payout/prepare', [FuneralAssistanceController::class, 'prepareCasePayout'])
        ->middleware(['identity.admin-account','identity.require-permission:community.funeral.payout.request','idempotency:require-identity']);
    Route::post('/cases/{caseId}/payout/approve', [FuneralAssistanceController::class, 'approveCasePayout'])
        ->middleware(['identity.admin-account','identity.require-permission:community.funeral.payout.approve','idempotency:require-identity']);
    Route::post('/cases/{caseId}/payout/hold-resolution', [FuneralAssistanceController::class, 'requestPayoutHoldResolution'])
        ->middleware(['identity.admin-account','identity.require-permission:community.funeral.payout.request','idempotency:require-identity']);
    Route::post('/cases/{caseId}/payout/hold-resolution/approve', [FuneralAssistanceController::class, 'approvePayoutHoldResolution'])
        ->middleware(['identity.admin-account','identity.require-permission:community.funeral.payout.approve','idempotency:require-identity']);
    Route::get('/organisations', [FuneralAssistanceController::class, 'organisations']);
    Route::get('/communities', [FuneralAssistanceController::class, 'communities']);
    Route::get('/communities/{communityId}/workspace', [FuneralAssistanceController::class, 'workspace']);
    Route::get('/communities/{communityId}/directory', [FuneralAssistanceController::class, 'directory']);
    Route::post('/communities', [FuneralAssistanceController::class, 'createCommunity'])
        ->middleware(['identity.require-permission:community.funeral.manage', 'idempotency:require-identity']);
    Route::post('/communities/{communityId}/staff', [FuneralAssistanceController::class, 'addStaff'])
        ->middleware(['identity.require-permission:community.funeral.manage', 'idempotency:require-identity']);
    Route::post('/communities/{communityId}/households', [FuneralAssistanceController::class, 'createHousehold'])
        ->middleware(['identity.require-permission:community.funeral.manage', 'idempotency:require-identity']);
    Route::post('/households/{householdId}/review', [FuneralAssistanceController::class, 'reviewHousehold'])
        ->middleware(['identity.require-permission:community.funeral.review', 'idempotency:require-identity']);
    Route::post('/households/{householdId}/representatives', [FuneralAssistanceController::class, 'addRepresentative'])
        ->middleware(['identity.require-permission:community.funeral.manage', 'idempotency:require-identity']);
    Route::post('/households/{householdId}/representatives/{representativeId}/verify', [FuneralAssistanceController::class, 'verifyRepresentative'])
        ->middleware(['identity.require-permission:community.funeral.review', 'idempotency:require-identity']);
    Route::post('/households/{householdId}/representatives/{representativeId}/revoke', [FuneralAssistanceController::class, 'revokeRepresentative'])
        ->middleware(['identity.require-permission:community.funeral.review', 'idempotency:require-identity']);
    Route::get('/households/{householdId}/invitation-link', [FuneralAssistanceController::class, 'householdInvitationLink']);
    Route::post('/communities/{communityId}/collections', [FuneralAssistanceController::class, 'createCollection'])
        ->middleware(['identity.require-permission:community.funeral.manage', 'idempotency:require-identity']);
    Route::patch('/collections/{collectionId}/beneficiary', [FuneralAssistanceController::class, 'changeBeneficiary'])
        ->middleware(['identity.require-permission:community.funeral.manage', 'idempotency:require-identity']);
    Route::post('/collections/{collectionId}/review', [FuneralAssistanceController::class, 'approve'])
        ->middleware(['identity.require-permission:community.funeral.review', 'idempotency:require-identity']);
    Route::post('/collections/{collectionId}/activate', [FuneralAssistanceController::class, 'activate'])
        ->middleware(['identity.require-permission:community.funeral.manage', 'idempotency:require-identity']);
    Route::get('/my/obligations', [FuneralAssistanceController::class, 'myObligations'])
        ->middleware('identity.require-permission:community.funeral.household.read');
    Route::post('/invitations/claim', [FuneralAssistanceController::class, 'claimHouseholdInvitation']);
    Route::post('/collections/{collectionId}/close', [FuneralAssistanceController::class, 'close'])
        ->middleware(['identity.require-permission:community.funeral.manage', 'idempotency:require-identity']);
    Route::get('/collections/{collectionId}/aggregate-report', [FuneralAssistanceController::class, 'report'])
        ->middleware('identity.require-permission:community.funeral.report');
    Route::get('/collections/{collectionId}/transactions', [FuneralAssistanceController::class, 'transactions'])
        ->middleware('identity.require-permission:community.funeral.report');
    Route::get('/collections/{collectionId}/transactions/export', [FuneralAssistanceController::class, 'exportTransactions'])
        ->middleware('identity.require-permission:community.funeral.report');
    Route::get('/collections/{collectionId}/offline-contribution-options', [FuneralAssistanceController::class, 'offlineContributionOptions'])
        ->middleware('identity.require-permission:community.funeral.manage');
    Route::post('/collections/{collectionId}/offline-contributions', [FuneralAssistanceController::class, 'recordOfflineContribution'])
        ->middleware(['identity.require-permission:community.funeral.manage', 'idempotency:require-identity']);
    Route::post('/offline-contributions/{contributionId}/review', [FuneralAssistanceController::class, 'reviewOfflineContribution'])
        ->middleware(['identity.require-permission:community.funeral.review', 'idempotency:require-identity']);
    Route::post('/collections/{collectionId}/offline-disbursements', [FuneralAssistanceController::class, 'requestOfflineDisbursement'])
        ->middleware(['identity.require-permission:community.funeral.payout.request', 'idempotency:require-identity']);
    Route::post('/offline-disbursements/{disbursementId}/review', [FuneralAssistanceController::class, 'reviewOfflineDisbursement'])
        ->middleware(['identity.require-permission:community.funeral.payout.approve', 'idempotency:require-identity']);
    Route::post('/collections/{collectionId}/carry-forward', [FuneralAssistanceController::class, 'requestCarryForward'])
        ->middleware(['identity.require-permission:community.funeral.manage', 'idempotency:require-identity']);
    Route::post('/collections/{collectionId}/carry-forward/approve', [FuneralAssistanceController::class, 'approveCarryForward'])
        ->middleware(['identity.require-permission:community.funeral.review', 'idempotency:require-identity']);
    Route::post('/collections/{collectionId}/archive', [FuneralAssistanceController::class, 'archive'])
        ->middleware(['identity.require-permission:community.funeral.manage', 'idempotency:require-identity']);
    Route::post('/collections/{collectionId}/payout-request', [FuneralAssistanceController::class, 'requestDisbursement'])
        ->middleware(['identity.require-permission:community.funeral.payout.request', 'idempotency:require-identity']);
    Route::post('/collections/{collectionId}/payout/approve', [FuneralAssistanceController::class, 'approveDisbursement'])
        ->middleware(['identity.require-permission:community.funeral.payout.approve', 'idempotency:require-identity']);
    Route::post('/collections/{collectionId}/payout/reject', [FuneralAssistanceController::class, 'rejectDisbursement'])
        ->middleware(['identity.require-permission:community.funeral.payout.approve', 'idempotency:require-identity']);
});
