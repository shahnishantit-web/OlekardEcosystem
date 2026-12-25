<?php

declare(strict_types=1);

namespace App\Modules\Events\Application;

use App\Modules\Events\Domain\Contracts\ComplimentaryAllocationApprovalContract;
use App\Modules\Events\Domain\Contracts\EventPublicationReadiness;
use App\Modules\Events\Domain\Contracts\EventWorkflowAuthorizer;
use App\Modules\Events\Domain\Contracts\OrganiserVerificationContract;
use App\Modules\Events\Domain\ValueObjects\ComplimentaryAllocationApprovalEvidence;
use App\Modules\Events\Domain\Permissions\EventPermissions;
use App\Modules\Identity\Domain\Contracts\IdentityModuleContract;
use DateTimeImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/** Fail-closed event review/publication state transitions. */
final class EventWorkflowService
{
    public function __construct(
        private readonly EventWorkflowAuthorizer $authorizer,
        private readonly EventPublicationReadiness $readiness,
        private readonly OrganiserVerificationContract $organiserVerification,
        private readonly ComplimentaryAllocationApprovalContract $complimentaryApproval,
        private readonly IdentityModuleContract $identity,
    ) {}

    private function db(): Connection
    {
        return DB::connection('community_services');
    }

    /** @return array<string, mixed> */
    public function submitForReview(string $eventId, string $actorId, int $expectedVersion, bool $separateReview = false): array
    {
        return $this->transition($eventId, $actorId, $expectedVersion, function (object $event) use ($actorId, $separateReview): array {
            $demo = (bool) ($event->is_demo ?? false);
            $this->authorize($actorId, (string) $event->organisation_id, (string) $event->id, 'submit', $demo);
            if (! in_array($event->workflow_state, ['draft', 'rejected', 'change_pending'], true)) {
                $this->invalid('workflow_state', 'Only an editable draft can be submitted for review.');
            }

            return [
                'workflow_state' => ! $demo && $separateReview ? 'pending_review' : 'pending_approval',
                'approval_workflow' => $demo ? 'admin_demo' : ($separateReview ? 'separate_review' : 'standard'),
                'submitted_version' => (int) $event->version,
                'approver_id' => null,
                'approved_version' => null,
                'event_reviewer_id' => null,
                'reviewed_version' => null,
                'price_approver_id' => null,
                'price_approved_version' => null,
                'rejection_reason' => null,
            ];
        });
    }

    /** Reviewer forwards the exact submitted version to an independent approver. */
    public function forwardForApproval(string $eventId, string $actorId, int $expectedVersion): array
    {
        return $this->transition($eventId, $actorId, $expectedVersion, function (object $event) use ($actorId): array {
            $this->authorize($actorId, (string) $event->organisation_id, (string) $event->id, 'publication', (bool) ($event->is_demo ?? false));
            if ($event->workflow_state !== 'pending_review' || $event->approval_workflow !== 'separate_review'
                || (int) $event->submitted_version !== (int) $event->version) {
                $this->invalid('workflow_state', 'This submitted version is not awaiting separate review.');
            }
            $this->requireNonContributor($event, $actorId, 'A contributor cannot review this event version.');
            return ['workflow_state' => 'pending_approval', 'event_reviewer_id' => $actorId,
                'reviewed_version' => (int) $event->version];
        });
    }

    /** @return array<string, mixed> */
    public function approvePrices(string $eventId, string $actorId, int $expectedVersion): array
    {
        return $this->transition($eventId, $actorId, $expectedVersion, function (object $event) use ($actorId): array {
            $demo = (bool) ($event->is_demo ?? false);
            $this->authorize($actorId, (string) $event->organisation_id, (string) $event->id, 'prices', $demo);
            $this->requireReviewable($event);
            if (! $demo) {
                $this->requireNonContributor($event, $actorId, 'A contributor to this event version cannot approve its ticket prices.');
            }
            if (($event->event_reviewer_id !== null && $event->event_reviewer_id === $actorId)
                || ($event->approver_id !== null && $event->approver_id === $actorId)) {
                $this->invalid('actor_id', 'The event reviewer and Finance price approver must be different people.');
            }

            return ['price_approver_id' => $actorId, 'price_approved_version' => (int) $event->version];
        });
    }

    /** @return array<string, mixed> */
    public function approvePublication(string $eventId, string $actorId, int $expectedVersion): array
    {
        return $this->transition($eventId, $actorId, $expectedVersion, function (object $event) use ($actorId): array {
            $demo = (bool) ($event->is_demo ?? false);
            $this->authorize($actorId, (string) $event->organisation_id, (string) $event->id, 'publication', $demo);
            if ($event->workflow_state !== 'pending_approval' || (int) $event->submitted_version !== (int) $event->version) {
                $this->invalid('workflow_state', 'The current submitted version is not awaiting approval.');
            }
            if (! $demo) {
                $this->requireNonContributor($event, $actorId, 'A contributor to this event version cannot approve its event review.');
            }
            if (! $demo && $event->approval_workflow === 'separate_review' && ($event->event_reviewer_id === null || $event->event_reviewer_id === $actorId)) {
                $this->invalid('actor_id', 'A separate reviewer must forward this version, and the reviewer and approver must be different people.');
            }
            if (! $demo && $event->price_approver_id !== null && $event->price_approver_id === $actorId) {
                $this->invalid('actor_id', 'The event reviewer and Finance price approver must be different people.');
            }

            return [
                'workflow_state' => 'approved',
                'event_reviewer_id' => $event->approval_workflow === 'separate_review' ? $event->event_reviewer_id : null,
                'reviewed_version' => (int) $event->version,
                'approver_id' => $actorId,
                'approved_version' => (int) $event->version,
            ];
        });
    }

    /** @return array<string, mixed> */
    public function publish(string $eventId, string $actorId, int $expectedVersion): array
    {
        return $this->transition($eventId, $actorId, $expectedVersion, function (object $event) use ($actorId): array {
            $demo = (bool) ($event->is_demo ?? false);
            $this->authorize($actorId, (string) $event->organisation_id, (string) $event->id, 'publish', $demo);
            if ($event->expires_at === null || $event->expiry_review_required || $event->schedule_review_required) {
                $this->invalid('expiry_on', 'A valid expiry date and reviewed schedule are required before publication.');
            }
            $categories = $this->categoryRows($event->id);
            $freeOnly = $this->isFreeOnly($categories);
            $approvalActorId = $event->approver_id ?? $event->event_reviewer_id;
            $approvedVersion = $event->approved_version ?? $event->reviewed_version;
            if ($event->workflow_state !== 'approved'
                || (int) $approvedVersion !== (int) $event->version
                || $approvalActorId === null
                || (int) $event->submitted_version !== (int) $event->version
                || (! $demo && $event->approval_workflow === 'separate_review' && $event->event_reviewer_id === $approvalActorId)
                || (! $freeOnly && ((int) $event->price_approved_version !== (int) $event->version
                    || $event->price_approver_id === null
                    || (! $demo && $approvalActorId === $event->price_approver_id)))) {
                $this->invalid('workflow_state', 'Current-version publication and Finance price approvals are required.');
            }

            $this->applyComplimentaryApprovalSnapshots($event, $categories);
            $organiserEvidence = $this->organiserVerification->evidenceForEventPublication(
                (string) $event->organisation_id,
                (string) $event->id,
            );
            $organiserEvidence->assertAppliesTo(
                (string) $event->organisation_id,
                (string) $event->id,
                new DateTimeImmutable('now'),
            );
            $draft = (array) $event;
            $this->readiness->assertPublishable($draft, $categories);
            $snapshot = $draft;
            $snapshot['sponsors'] = json_decode((string) $event->sponsors, true, 512, JSON_THROW_ON_ERROR);
            $snapshot['categories'] = $categories;
            $snapshot['scheduled_days'] = $this->scheduledDays((string) $event->id);
            $snapshot['organiser_verification_snapshot'] = $organiserEvidence->toSnapshot();
            unset($snapshot['published_snapshot'], $snapshot['rejection_reason']);

            return [
                'workflow_state' => 'published',
                'published_version' => (int) $event->version,
                'published_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                // Keep paid sales closed until a separately authorized operator resumes them.
                'sales_state' => 'paused',
            ];
        });
    }

    /** @return array<string, mixed> */
    public function reject(string $eventId, string $actorId, int $expectedVersion, string $reason): array
    {
        return $this->transition($eventId, $actorId, $expectedVersion, function (object $event) use ($actorId, $reason): array {
            $demo = (bool) ($event->is_demo ?? false);
            $this->authorize($actorId, (string) $event->organisation_id, (string) $event->id, 'publication', $demo);
            if (! in_array($event->workflow_state, ['pending_review', 'pending_approval'], true)
                || (int) $event->submitted_version !== (int) $event->version) {
                $this->invalid('workflow_state', 'Only the current submitted version can be returned for changes.');
            }
            if (! $demo) {
                $this->requireNonContributor($event, $actorId, 'A contributor to this event version cannot approve its event review.');
            }
            if (trim($reason) === '') {
                $this->invalid('reason', 'A rejection reason is required.');
            }

            return [
                'workflow_state' => 'rejected',
                'event_reviewer_id' => $actorId,
                'reviewed_version' => (int) $event->version,
                'approver_id' => null,
                'approved_version' => null,
                'rejection_reason' => mb_substr(trim($reason), 0, 1000),
                'sales_state' => $event->published_version === null ? 'not_published' : 'paused',
            ];
        });
    }

    /** @return array<string, mixed> */
    public function resumeSales(string $eventId, string $actorId, int $expectedVersion): array
    {
        return $this->transition($eventId, $actorId, $expectedVersion, function (object $event) use ($actorId): array {
            abort_unless(! (bool) ($event->is_demo ?? false), 409, 'Sales cannot be resumed for a local demo event.');
            $this->authorize($actorId, (string) $event->organisation_id, (string) $event->id, 'resume');
            $canResumePublished = $event->workflow_state === 'published'
                && (int) $event->published_version === (int) $event->version;
            $canResumePriorSnapshot = $event->workflow_state === 'rejected' && $event->published_version !== null;
            if (! $canResumePublished && ! $canResumePriorSnapshot) {
                $this->invalid('workflow_state', 'Only a published version or a rejected edit with a prior published version can resume sales.');
            }

            $snapshot = json_decode((string) $event->published_snapshot, true, 512, JSON_THROW_ON_ERROR);
            $snapshotCategories = $snapshot['categories'] ?? [];
            $this->applyComplimentaryApprovalSnapshots($event, $snapshotCategories);
            $snapshot['categories'] = $snapshotCategories;
            $this->readiness->assertPublishable($snapshot, $snapshotCategories);
            $now = new DateTimeImmutable('now');
            $salesStart = new DateTimeImmutable((string) $snapshot['sales_start_at']);
            $salesEnd = new DateTimeImmutable((string) $snapshot['sales_end_at']);
            if ($now < $salesStart || $now >= $salesEnd) {
                $this->invalid('sales_state', 'Sales can resume only inside the approved sales window.');
            }

            return ['sales_state' => 'active'];
        });
    }

    /** @return array<string, mixed> */
    private function transition(string $eventId, string $actorId, int $expectedVersion, callable $change): array
    {
        return $this->db()->transaction(function () use ($eventId, $actorId, $expectedVersion, $change): array {
            $live = $this->db()->table('community_services.event_drafts')->where('id', $eventId)->lockForUpdate()->first();
            abort_if($live === null, 404);
            $revision = $this->db()->table('community_services.event_draft_revisions')->where('event_id', $eventId)->lockForUpdate()->first();
            $event = $live;
            if ($revision !== null) {
                $event = (object) array_merge((array) $live, (array) json_decode((string) $revision->content, true, 512, JSON_THROW_ON_ERROR), [
                    'workflow_state' => $revision->workflow_state,
                    'approval_workflow' => $revision->approval_workflow,
                    'submitted_version' => $revision->submitted_version,
                    'event_reviewer_id' => $revision->event_reviewer_id,
                    'reviewed_version' => $revision->reviewed_version,
                    'approver_id' => $revision->approver_id,
                    'approved_version' => $revision->approved_version,
                    'price_approver_id' => $revision->price_approver_id,
                    'price_approved_version' => $revision->price_approved_version,
                    'rejection_reason' => $revision->rejection_reason,
                ]);
            }
            if (($event->lifecycle_state ?? 'active') !== 'active') {
                abort(409, 'A cancelled event cannot transition workflow or sales state.');
            }
            if ((int) ($revision?->version ?? $live->version) !== $expectedVersion) {
                abort(409, 'Event version changed; reload before continuing.');
            }

            $fields = $change($event);
            $action = match (true) {
                array_key_exists('workflow_state', $fields) => 'workflow_'.$fields['workflow_state'],
                array_key_exists('sales_state', $fields) => 'workflow_sales_'.$fields['sales_state'],
                array_key_exists('price_approver_id', $fields) => 'workflow_prices_approved',
                default => throw new \LogicException('Workflow transition has no audit action.'),
            };
            if ($revision !== null) {
                unset($fields['sales_state']);
            }
            if ($revision !== null && ($fields['workflow_state'] ?? null) === 'published') {
                $this->applyRevision($live, $revision, $fields);
            } elseif ($revision !== null) {
                $this->db()->table('community_services.event_draft_revisions')->where('event_id', $eventId)->update($fields + ['updated_at' => now()]);
            } else {
                $this->db()->table('community_services.event_drafts')->where('id', $eventId)->update($fields + ['updated_at' => now()]);
            }
            $this->db()->table('community_services.event_draft_audit')->insert([
                'id' => (string) Uuid::uuid7(),
                'event_id' => $eventId,
                'actor_id' => $actorId,
                'admin_account_id' => DB::connection('identity')->table('identity.admin_users')
                    ->where('identity_user_id', $actorId)->where('status', 'active')->value('id'),
                'action' => $action,
                'version' => $expectedVersion,
                'comment' => isset($fields['rejection_reason']) ? $fields['rejection_reason'] : null,
                'created_at' => now(),
            ]);

            return $this->get($eventId);
        });
    }

    /** @return array<string, mixed> */
    private function get(string $eventId): array
    {
        $live = $this->db()->table('community_services.event_drafts')->where('id', $eventId)->first();
        abort_if($live === null, 404);
        $event = (array) $live;
        $revision = $this->db()->table('community_services.event_draft_revisions')->where('event_id', $eventId)->first();
        if ($revision !== null) {
            $event = array_merge($event, (array) json_decode((string) $revision->content, true, 512, JSON_THROW_ON_ERROR), [
                'workflow_state' => $revision->workflow_state, 'approval_workflow' => $revision->approval_workflow,
                'submitted_version' => $revision->submitted_version, 'event_reviewer_id' => $revision->event_reviewer_id,
                'reviewed_version' => $revision->reviewed_version, 'approver_id' => $revision->approver_id,
                'approved_version' => $revision->approved_version, 'price_approver_id' => $revision->price_approver_id,
                'price_approved_version' => $revision->price_approved_version, 'rejection_reason' => $revision->rejection_reason,
                'revision_pending' => true,
            ]);
        }
        $event['sponsors'] = is_string($event['sponsors']) ? json_decode((string) $event['sponsors'], true, 512, JSON_THROW_ON_ERROR) : ($event['sponsors'] ?? []);
        $event['published_snapshot'] = $event['published_snapshot'] === null
            ? null
            : json_decode((string) $event['published_snapshot'], true, 512, JSON_THROW_ON_ERROR);
        $event['categories'] = $this->categoryRows($eventId);
        $event['scheduled_days'] = $this->scheduledDays($eventId);

        return $event;
    }

    /** @return array<int, array<string, mixed>> */
    private function categoryRows(string $eventId): array
    {
        $revision = $this->db()->table('community_services.event_draft_revisions')->where('event_id', $eventId)->first();
        if ($revision !== null) {
            return json_decode((string) $revision->categories, true, 512, JSON_THROW_ON_ERROR);
        }
        return $this->db()->table('community_services.event_draft_categories')->where('event_id', $eventId)
            ->orderBy('name')->get([
                'id', 'name', 'capacity', 'price_minor', 'allocation_type', 'complimentary_quota', 'max_per_person',
            ])->map(static fn (object $row): array => (array) $row)->all();
    }

    /** Apply an approved staged version in one transaction, then atomically switch the public version. */
    private function applyRevision(object $live, object $revision, array $publicationFields): void
    {
        $eventId = (string) $live->id;
        $content = (array) json_decode((string) $revision->content, true, 512, JSON_THROW_ON_ERROR);
        $liveDays = $this->db()->table('community_services.event_days')->where('event_id', $eventId)->orderBy('local_date')->pluck('local_date')->map(static fn ($day): string => (string) $day)->all();
        $proposedDays = array_column(json_decode((string) $revision->scheduled_days, true, 512, JSON_THROW_ON_ERROR), 'local_date');
        sort($liveDays); sort($proposedDays);
        $hasCommitments = $this->db()->table('community_services.event_tickets')->where('event_id', $eventId)->exists()
            || $this->db()->table('community_services.event_free_registrations')->where('event_id', $eventId)->where('status', 'registered')->exists()
            || $this->db()->table('community_services.event_orders')->where('event_id', $eventId)->exists()
            || $this->db()->table('community_services.event_inventory_holds')->where('event_id', $eventId)->where('status', 'held')->where('expires_at', '>', now())->exists();
        if ($hasCommitments) {
            abort_if(($content['ticketing_mode'] ?? 'single_day') !== ($live->ticketing_mode ?? 'single_day') || $proposedDays !== $liveDays, 409,
                'The event schedule acquired ticket commitments while the revision was under review. Revise and resubmit.');
        }
        if ($live->currency_locked_at !== null) {
            abort_if(($content['venue_country_code'] ?? null) !== $live->venue_country_code || ($content['event_format'] ?? null) !== $live->event_format, 409,
                'The event location scope became locked while the revision was under review. Revise and resubmit.');
        }
        $issued = (int) $this->db()->table('community_services.event_tickets')->where('event_id', $eventId)->count()
            + (int) $this->db()->table('community_services.event_free_registrations')->where('event_id', $eventId)->where('status', 'registered')->count();
        $held = (int) $this->db()->table('community_services.event_inventory_holds')->where('event_id', $eventId)
            ->where('status', 'held')->where('expires_at', '>', now())->sum('quantity');
        abort_if((int) ($content['capacity'] ?? 0) < $issued + $held, 409,
            'The event capacity is now lower than existing ticket commitments. Revise and resubmit.');
        unset($content['id'], $content['organisation_id'], $content['created_by'], $content['created_at'], $content['updated_at']);
        $publicationFields = array_merge($publicationFields, [
            'approval_workflow' => $revision->approval_workflow,
            'submitted_version' => $revision->submitted_version,
            'event_reviewer_id' => $revision->event_reviewer_id,
            'reviewed_version' => $revision->reviewed_version,
            'approver_id' => $revision->approver_id,
            'approved_version' => $revision->approved_version,
            'price_approver_id' => $revision->price_approver_id,
            'price_approved_version' => $revision->price_approved_version,
            'rejection_reason' => null,
        ]);
        $this->db()->table('community_services.event_drafts')->where('id', $eventId)->update(array_merge($content, $publicationFields, ['updated_at' => now()]));
        $categories = json_decode((string) $revision->categories, true, 512, JSON_THROW_ON_ERROR);
        $retained = [];
        foreach ($categories as $category) {
            $prior = $this->db()->table('community_services.event_draft_categories')->where('event_id', $eventId)->where('id', $category['id'])->first();
            if ($prior !== null) {
                $held = (int) $this->db()->table('community_services.event_inventory_holds')->where('event_id', $eventId)
                    ->where('category_id', $prior->id)->where('status', 'held')->where('expires_at', '>', now())->sum('quantity');
                abort_if((int) $category['capacity'] < (int) $prior->issued_quantity + $held, 409,
                    'The approved category capacity is now lower than issued tickets plus active holds. Revise and resubmit.');
            }
            $this->db()->table('community_services.event_draft_categories')->updateOrInsert(
                ['id' => $category['id']], $category + ['event_id' => $eventId, 'created_at' => now(), 'updated_at' => now()],
            );
            $retained[] = $category['id'];
        }
        $removedCategories = $this->db()->table('community_services.event_draft_categories')->where('event_id', $eventId)
            ->when($retained !== [], fn ($query) => $query->whereNotIn('id', $retained))->get(['id', 'issued_quantity']);
        foreach ($removedCategories as $prior) {
            $held = $this->db()->table('community_services.event_inventory_holds')->where('event_id', $eventId)
                ->where('category_id', $prior->id)->where('status', 'held')->where('expires_at', '>', now())->exists();
            abort_if((int) $prior->issued_quantity > 0 || $held, 409,
                'A category acquired ticket commitments while the revision was under review. Revise and resubmit.');
        }
        if ($retained === []) {
            $this->db()->table('community_services.event_draft_categories')->where('event_id', $eventId)->delete();
        } else {
            $this->db()->table('community_services.event_draft_categories')->where('event_id', $eventId)->whereNotIn('id', $retained)->delete();
        }
        $days = json_decode((string) $revision->scheduled_days, true, 512, JSON_THROW_ON_ERROR);
        $retainedDays = [];
        $retainedDates = array_column($days, 'local_date');
        $removedDays = $this->db()->table('community_services.event_days')->where('event_id', $eventId)
            ->when($retainedDays !== [], fn ($query) => $query->whereNotIn('local_date', $retainedDates))->get(['id', 'local_date']);
        foreach ($removedDays as $priorDay) {
            $ticketed = $this->db()->table('community_services.event_ticket_days as ticket_day')
                ->join('community_services.event_tickets as ticket', 'ticket.id', '=', 'ticket_day.ticket_id')
                ->where('ticket_day.event_day_id', $priorDay->id)->exists();
            abort_if($ticketed, 409, 'A scheduled date acquired ticket commitments while the revision was under review. Revise and resubmit.');
        }
        foreach ($days as $day) {
            $this->db()->table('community_services.event_days')->updateOrInsert(
                ['id' => $day['id']], $day + ['event_id' => $eventId, 'created_at' => now(), 'updated_at' => now()],
            );
            $retainedDays[] = $day['id'];
        }
        if ($retainedDays === []) {
            $this->db()->table('community_services.event_days')->where('event_id', $eventId)->delete();
        } else {
            $this->db()->table('community_services.event_days')->where('event_id', $eventId)->whereNotIn('id', $retainedDays)->delete();
        }
        $this->db()->table('community_services.event_draft_revisions')->where('event_id', $eventId)->delete();
    }

    /** @return list<array{id: string, local_date: string, capacity: ?int}> */
    private function scheduledDays(string $eventId): array
    {
        $revision = $this->db()->table('community_services.event_draft_revisions')->where('event_id', $eventId)->first();
        if ($revision !== null) {
            return json_decode((string) $revision->scheduled_days, true, 512, JSON_THROW_ON_ERROR);
        }
        return $this->db()->table('community_services.event_days')->where('event_id', $eventId)->orderBy('local_date')
            ->get(['id', 'local_date', 'capacity'])->map(static fn ($day): array => [
                'id' => (string) $day->id, 'local_date' => (string) $day->local_date,
                'capacity' => $day->capacity === null ? null : (int) $day->capacity,
            ])->all();
    }

    private function authorize(string $actorId, string $organisationId, string $eventId, string $operation, bool $demo = false): void
    {
        if ($demo) {
            abort_unless(app()->environment(['local', 'testing'])
                && $this->identity->hasPermission($actorId, EventPermissions::DEMO_WORKFLOW_MANAGE), 403,
                'The local demo event workflow is unavailable or the Admin is not authorized.');

            return;
        }

        switch ($operation) {
            case 'submit':
                $this->authorizer->assertCanSubmit($actorId, $organisationId, $eventId);
                break;
            case 'publication':
                $this->authorizer->assertCanApprovePublication($actorId, $organisationId, $eventId);
                break;
            case 'prices':
                $this->authorizer->assertCanApprovePrices($actorId, $organisationId, $eventId);
                break;
            case 'publish':
                $this->authorizer->assertCanPublish($actorId, $organisationId, $eventId);
                break;
            case 'resume':
                $this->authorizer->assertCanResumeSales($actorId, $organisationId, $eventId);
                break;
            default:
                throw new \LogicException('Unknown event workflow operation.');
        }
    }

    private function requirePendingReview(object $event): void
    {
        if ($event->workflow_state !== 'pending_review') {
            $this->invalid('workflow_state', 'The current event version is not awaiting review.');
        }
    }

    private function requireReviewable(object $event): void
    {
        if (! in_array($event->workflow_state, ['pending_review', 'pending_approval', 'approved'], true)
            || ($event->workflow_state === 'approved' && (int) $event->reviewed_version !== (int) $event->version)) {
            $this->invalid('workflow_state', 'The current event version is not awaiting review or price approval.');
        }
    }

    private function requireNonContributor(object $event, string $actorId, string $message): void
    {
        $isContributor = $this->db()->table('community_services.event_draft_version_contributors')
            ->where('event_id', $event->id)->where('version', $event->version)->where('actor_id', $actorId)->exists();
        if ($isContributor) {
            $this->invalid('actor_id', $message);
        }
    }

    /** @param array<int, array<string, mixed>> $categories */
    private function isFreeOnly(array $categories): bool
    {
        if ($categories === []) {
            return false;
        }

        foreach ($categories as $category) {
            if (! in_array((string) ($category['allocation_type'] ?? 'paid'), ['free', 'complimentary'], true)
                || (int) ($category['price_minor'] ?? -1) !== 0) {
                return false;
            }
        }

        return true;
    }

    /** @param array<int, array<string, mixed>> $categories */
    private function applyComplimentaryApprovalSnapshots(object $event, array &$categories): void
    {
        foreach ($categories as &$category) {
            if (($category['allocation_type'] ?? null) === 'complimentary') {
                $evidence = $this->complimentaryApproval->approvalEvidence(
                    (string) $event->organisation_id,
                    (string) $event->id,
                    (string) $category['id'],
                );
                if (! $evidence instanceof ComplimentaryAllocationApprovalEvidence) {
                    $this->invalid('complimentary_approval', 'Complimentary allocation approval evidence is unavailable.');
                }
                $evidence->assertAppliesTo(
                    (string) $event->organisation_id,
                    (string) $event->id,
                    (string) $category['id'],
                    (int) ($category['complimentary_quota'] ?? 0),
                    new DateTimeImmutable('now'),
                );
                $category['complimentary_approval_snapshot'] = $evidence->toSnapshot();
            }
        }
        unset($category);
    }

    private function invalid(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
