<?php

declare(strict_types=1);

namespace App\Modules\Events\Application;

use App\Modules\Events\Domain\Contracts\EventDraftAuthorizer;
use App\Modules\Events\Domain\Contracts\EventOrganisationMembershipAuthority;
use App\Modules\Events\Domain\Permissions\EventPermissions;
use App\Modules\Events\Domain\Permissions\EventOrganisationPermissions;
use App\Modules\Events\Domain\ValueObjects\EventVenueCountryCode;
use App\Modules\Identity\Domain\Contracts\IdentityModuleContract;
use App\Modules\Platform\Domain\Contracts\AuditServiceInterface;
use App\Modules\Platform\Domain\ValueObjects\AuditEventData;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/** Draft data only: no publication, inventory, payment, ticket or admission capability. */
final class EventDraftService
{
    public function __construct(
        private readonly EventOrganisationMembershipAuthority $membership,
        private readonly EventDraftAuthorizer $authorizer,
        private readonly IdentityModuleContract $identity,
    ) {}

    private function db(): Connection
    {
        return DB::connection('community_services');
    }

    /** @return list<array{id: string, display_name: string, registry_reference: string, status: string}> */
    public function authoringOrganisations(string $actorId): array
    {
        if ($this->canManageDemoWorkflows($actorId)) {
            return $this->db()->table('community_services.event_organisations')
                ->where('status', 'active')->orderBy('display_name')
                ->get(['id', 'display_name', 'registry_reference', 'status'])
                ->map(static fn ($row): array => (array) $row)->all();
        }

        $canCreate = $this->identity->hasPermission($actorId, EventPermissions::CREATE);
        $canRead = $this->identity->hasPermission($actorId, EventPermissions::READ);
        $canManageOrganisationStaff = $this->identity->hasPermission($actorId, EventOrganisationPermissions::STAFF_MANAGE);
        if (! $canCreate && ! $canRead && ! $canManageOrganisationStaff) {
            return [];
        }

        $organisationIds = [];
        if ($canCreate) {
            $organisationIds = $this->db()->table('community_services.event_authority_assignments')
                ->where('scope_type', 'organisation')->whereColumn('scope_id', 'organisation_id')
                ->where('actor_id', $actorId)->where('permission_slug', EventPermissions::CREATE)
                ->whereNull('revoked_at')->distinct()->pluck('organisation_id')
                ->map(static fn ($id): string => (string) $id)->all();
        }
        if ($canManageOrganisationStaff) {
            $managedIds = $this->db()->table('community_services.event_organisation_staff_affiliations')
                ->where('user_id', $actorId)->where('status', 'active')->distinct()->pluck('organisation_id')
                ->map(static fn ($id): string => (string) $id)->all();
            $organisationIds = array_values(array_unique(array_merge($organisationIds, $managedIds)));
        }
        if ($canRead) {
            $organisationReadIds = $this->db()->table('community_services.event_authority_assignments')
                ->where('scope_type', 'organisation')->whereColumn('scope_id', 'organisation_id')
                ->where('actor_id', $actorId)->where('permission_slug', EventPermissions::READ)
                ->whereNull('revoked_at')->distinct()->pluck('organisation_id')
                ->map(static fn ($id): string => (string) $id)->all();
            $eventReadIds = $this->db()->table('community_services.event_authority_assignments as authority')
                ->join('community_services.event_drafts as event', function ($join): void {
                    $join->on('event.id', '=', 'authority.event_id')
                        ->on('event.organisation_id', '=', 'authority.organisation_id');
                })
                ->where('authority.scope_type', 'event')->where('authority.actor_id', $actorId)
                ->where('authority.permission_slug', EventPermissions::READ)->whereNull('authority.revoked_at')
                ->distinct()->pluck('event.organisation_id')
                ->map(static fn ($id): string => (string) $id)->all();
            $organisationIds = array_values(array_unique(array_merge($organisationIds, $organisationReadIds, $eventReadIds)));
        }

        if ($organisationIds === []) {
            return [];
        }

        return $this->db()->table('community_services.event_organisations as organisation')
            ->join('community_services.event_organisation_staff_affiliations as affiliation', function ($join) use ($actorId): void {
                $join->on('affiliation.organisation_id', '=', 'organisation.id')
                    ->where('affiliation.user_id', '=', $actorId)->where('affiliation.status', '=', 'active');
            })
            ->whereIn('organisation.id', $organisationIds)
            ->where('organisation.status', 'active')
            ->orderBy('organisation.display_name')
            ->get(['organisation.id', 'organisation.display_name', 'organisation.registry_reference', 'organisation.status'])
            ->map(static fn ($row): array => (array) $row)
            ->all();
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function create(string $organisationId, string $actorId, array $input, bool $demoWorkflow = false): array
    {
        if ($demoWorkflow) {
            $this->assertDemoWorkflowAllowed($actorId);
            abort_unless($this->db()->table('community_services.event_organisations')->where('id', $organisationId)->where('status', 'active')->exists(), 404,
                'An active approved event organisation is required.');
        } else {
            $this->membership->assertActiveStaffAffiliation($actorId, $organisationId);
            $this->authorizer->assertCanCreate($actorId, $organisationId);
        }
        $data = $this->validateDraft($input);
        $start = $this->parseEventInstant($data['starts_at'], (string) $data['timezone'], 'starts_at');
        if ($start <= new DateTimeImmutable('now', new DateTimeZone('UTC'))) {
            throw ValidationException::withMessages(['starts_at' => 'The event start must be in the future. Events cannot be created for past dates or times.']);
        }
        $id = (string) Uuid::uuid7();
        $this->db()->transaction(function () use ($id, $organisationId, $actorId, $data, $demoWorkflow): void {
            $this->db()->table('community_services.event_drafts')->insert($this->fields($data) + [
                'id' => $id, 'organisation_id' => $organisationId, 'created_by' => $actorId,
                'is_demo' => $demoWorkflow, 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->recordVersionContributors($id, 1, [$actorId]);
            $this->insertCategories($id, $data['categories']);
            $this->syncEventDays($id, $data['scheduled_days']);
            $this->audit($id, $actorId, 'created', 1);
        });

        return $this->present($id);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function update(string $eventId, string $actorId, int $expectedVersion, array $input): array
    {
        $this->db()->transaction(function () use ($eventId, $actorId, $expectedVersion, $input): void {
            $draft = $this->db()->table('community_services.event_drafts')->where('id', $eventId)->lockForUpdate()->first();
            abort_if($draft === null, 404);
            abort_unless(($draft->lifecycle_state ?? 'active') === 'active', 409, 'A cancelled event cannot be edited.');
            $revision = $this->db()->table('community_services.event_draft_revisions')->where('event_id', $eventId)->lockForUpdate()->first();
            abort_if($revision === null && in_array((string) $draft->workflow_state, ['pending_review', 'pending_approval', 'approved'], true), 409,
                'A submitted or approved version is locked. Return it for changes before creating another version.');
            abort_if($revision !== null && in_array((string) $revision->workflow_state, ['pending_review', 'pending_approval', 'approved'], true), 409,
                'A submitted or approved version is locked. Return it for changes before creating another version.');
            if ((bool) ($draft->is_demo ?? false)) {
                $this->assertDemoWorkflowAllowed($actorId);
            } else {
                $this->membership->assertActiveStaffAffiliation($actorId, (string) $draft->organisation_id);
                $this->authorizer->assertCanUpdate($actorId, (string) $draft->organisation_id, $eventId);
            }
            $currentVersion = $revision === null ? (int) $draft->version : (int) $revision->version;
            if ($currentVersion !== $expectedVersion) {
                abort(409, 'Event draft has changed; reload before editing.');
            }
            $contributors = $this->db()->table('community_services.event_draft_version_contributors')
                ->where('event_id', $eventId)->where('version', $currentVersion)->pluck('actor_id')->map(static fn ($id): string => (string) $id)->all();
            $contributors[] = (string) $draft->created_by;
            $contributors[] = $actorId;
            $data = $this->validateDraft($input);
            $priorContent = $revision === null ? (array) $draft : (array) json_decode((string) $revision->content, true, 512, JSON_THROW_ON_ERROR);
            $current = (object) array_merge((array) $draft, $priorContent);
            $countryChanged = ($data['venue_country_code'] ?? null) !== $current->venue_country_code;
            $formatChanged = $data['event_format'] !== $current->event_format;
            $dayRows = $revision === null
                ? $this->db()->table('community_services.event_days')->where('event_id', $eventId)->orderBy('local_date')->pluck('local_date')->map(static fn ($date): string => (string) $date)->all()
                : collect(json_decode((string) $revision->scheduled_days, true, 512, JSON_THROW_ON_ERROR))->pluck('local_date')->all();
            $hasIssuedTickets = $this->db()->table('community_services.event_tickets')->where('event_id', $eventId)->exists();
            $hasRegistrations = $this->db()->table('community_services.event_free_registrations')
                ->where('event_id', $eventId)->where('status', 'registered')->exists();
            $hasOrders = $this->db()->table('community_services.event_orders')->where('event_id', $eventId)->exists();
            $hasActiveHolds = $this->db()->table('community_services.event_inventory_holds')->where('event_id', $eventId)
                ->where('status', 'held')->where('expires_at', '>', now())->exists();
            $hasIssuedEntitlements = $hasIssuedTickets || $hasRegistrations || $hasOrders || $hasActiveHolds;
            if ($hasIssuedEntitlements && (($data['ticketing_mode'] ?? 'single_day') !== ($draft->ticketing_mode ?? 'single_day') || $data['scheduled_days'] !== $dayRows)) {
                abort(409, 'Ticketing mode and scheduled days cannot change after a registration, ticket, order, or active hold exists. Existing entitlements remain valid; use the approved event change policy.');
            }
            if ($current->currency_locked_at !== null && ($countryChanged || $formatChanged)) {
                abort(409, 'Event location scope cannot change after the first inventory hold or durable order.');
            }
            $version = $currentVersion + 1;
            if ($draft->published_version !== null) {
                $content = array_merge((array) $draft, $this->fields($data, preserveCurrency: true), ['version' => $version]);
                if (($content['expires_at'] ?? null) instanceof \DateTimeInterface) {
                    $content['expires_at'] = $content['expires_at']->format('Y-m-d H:i:sP');
                }
                $priorCategories = $revision === null
                    ? $this->db()->table('community_services.event_draft_categories')->where('event_id', $eventId)->get()->keyBy('name')
                    : collect(json_decode((string) $revision->categories, true, 512, JSON_THROW_ON_ERROR))->keyBy('name');
                $categories = [];
                foreach ($data['categories'] as $category) {
                    $prior = $priorCategories->get($category['name']);
                    $live = $this->db()->table('community_services.event_draft_categories')->where('event_id', $eventId)->where('name', $category['name'])->first();
                    $activeHolds = $live === null ? 0 : (int) $this->db()->table('community_services.event_inventory_holds')
                        ->where('event_id', $eventId)->where('category_id', $live->id)->where('status', 'held')->where('expires_at', '>', now())->sum('quantity');
                    if ($live !== null && (int) $category['capacity'] < (int) $live->issued_quantity + $activeHolds) {
                        throw ValidationException::withMessages(['categories' => 'Category capacity cannot be lower than issued tickets plus active holds.']);
                    }
                    $categories[] = [
                        'id' => (string) ($prior?->id ?? $live?->id ?? Uuid::uuid7()), 'name' => $category['name'],
                        'capacity' => (int) $category['capacity'], 'price_minor' => (int) $category['price_minor'],
                        'allocation_type' => $category['allocation_type'] ?? 'paid',
                        'complimentary_quota' => $category['complimentary_quota'] ?? null,
                        'max_per_person' => $category['max_per_person'] ?? null,
                    ];
                }
                foreach ($priorCategories as $prior) {
                    $live = $this->db()->table('community_services.event_draft_categories')->where('event_id', $eventId)->where('id', $prior->id)->first();
                    if ($live !== null && ! in_array($live->name, array_column($categories, 'name'), true)) {
                        $activeHold = $this->db()->table('community_services.event_inventory_holds')->where('category_id', $live->id)->where('status', 'held')->where('expires_at', '>', now())->exists();
                        abort_if((int) $live->issued_quantity > 0 || $activeHold, 409, 'A ticket category with commitments cannot be removed.');
                    }
                }
                $dayIds = $revision === null
                    ? $this->db()->table('community_services.event_days')->where('event_id', $eventId)->get()->keyBy('local_date')
                    : collect(json_decode((string) $revision->scheduled_days, true, 512, JSON_THROW_ON_ERROR))->keyBy('local_date');
                $scheduledDays = array_map(static fn (string $date): array => [
                    'id' => (string) ($dayIds->get($date)?->id ?? Uuid::uuid7()), 'local_date' => $date,
                    'capacity' => (int) $data['capacity'],
                ], $data['scheduled_days']);
                $this->db()->table('community_services.event_draft_revisions')->updateOrInsert(['event_id' => $eventId], [
                    'id' => (string) ($revision->id ?? Uuid::uuid7()), 'version' => $version,
                    'content' => json_encode($content, JSON_THROW_ON_ERROR), 'categories' => json_encode($categories, JSON_THROW_ON_ERROR),
                    'scheduled_days' => json_encode($scheduledDays, JSON_THROW_ON_ERROR), 'workflow_state' => 'change_pending',
                    'approval_workflow' => 'standard', 'submitted_version' => null, 'event_reviewer_id' => null,
                    'reviewed_version' => null, 'approver_id' => null, 'approved_version' => null,
                    'price_approver_id' => null, 'price_approved_version' => null, 'rejection_reason' => null,
                    'created_at' => $revision?->created_at ?? now(), 'updated_at' => now(),
                ]);
                $this->recordVersionContributors($eventId, $version, $contributors);
                $this->audit($eventId, $actorId, 'updated', $version);
                return;
            }
            $workflowState = $draft->published_version === null ? 'draft' : 'change_pending';
            $this->db()->table('community_services.event_drafts')->where('id', $eventId)->update(
                $this->fields($data, preserveCurrency: true) + [
                    'version' => $version,
                    'workflow_state' => $workflowState,
                    'sales_state' => $draft->published_version === null ? 'not_published' : 'paused',
                    'event_reviewer_id' => null,
                    'reviewed_version' => null,
                    'price_approver_id' => null,
                    'price_approved_version' => null,
                    'rejection_reason' => null,
                    'updated_at' => now(),
                ],
            );
            $this->recordVersionContributors($eventId, $version, $contributors);
            $this->syncCategories($eventId, $data['categories']);
            $this->syncEventDays($eventId, $data['scheduled_days']);
            $this->shortenHoldsForEarlierEventStart($eventId, $this->parseEventInstant(
                $data['starts_at'], (string) $data['timezone'], 'starts_at',
            ));
            $this->audit($eventId, $actorId, 'updated', $version);
        });

        return $this->present($eventId);
    }

    /** @return array<string, mixed> */
    public function get(string $eventId, string $actorId): array
    {
        $draft = $this->db()->table('community_services.event_drafts')->where('id', $eventId)->first();
        abort_if($draft === null, 404);
        if ((bool) ($draft->is_demo ?? false)) {
            $this->assertDemoWorkflowAllowed($actorId);
        } else {
            $this->authorizer->assertCanRead($actorId, (string) $draft->organisation_id, $eventId);
            $this->membership->assertActiveStaffAffiliation($actorId, (string) $draft->organisation_id);
        }

        return $this->present($eventId);
    }

    /** @return list<array<string, mixed>> */
    public function listForOrganisation(string $organisationId, string $actorId, ?string $search = null): array
    {
        $demoOnly = $this->canManageDemoWorkflows($actorId);
        if ($demoOnly) {
            abort_unless($this->db()->table('community_services.event_organisations')->where('id', $organisationId)->where('status', 'active')->exists(), 404,
                'An active approved event organisation is required.');
        } else {
            $this->membership->assertActiveStaffAffiliation($actorId, $organisationId);
            $this->authorizer->assertCanList($actorId, $organisationId);
            $this->reportUnverifiedCreators($organisationId);
        }

        $query = $this->db()->table('community_services.event_drafts as event')
            ->where('event.organisation_id', $organisationId);
        if ($demoOnly) {
            $query->where('event.is_demo', true);
        } elseif ($this->isCreatorScopedActor($actorId)) {
            $query->where('event.created_by', $actorId);
        } else {
            $query->where(static function ($scope) use ($actorId, $organisationId): void {
                $scope->where('event.created_by', $actorId)
                    ->orWhereExists(static function ($assignment) use ($actorId): void {
                        $assignment->selectRaw('1')->from('community_services.event_authority_assignments as authority')
                            ->whereColumn('authority.event_id', 'event.id')
                            ->whereColumn('authority.organisation_id', 'event.organisation_id')
                            ->where('authority.scope_type', 'event')->where('authority.actor_id', $actorId)
                            ->where('authority.permission_slug', EventPermissions::READ)
                            ->whereNull('authority.revoked_at');
                    })->orWhereExists(static function ($assignment) use ($actorId, $organisationId): void {
                        $assignment->selectRaw('1')->from('community_services.event_authority_assignments as authority')
                            ->whereColumn('authority.organisation_id', 'event.organisation_id')
                            ->where('authority.scope_type', 'organisation')->where('authority.scope_id', $organisationId)
                            ->where('authority.actor_id', $actorId)->where('authority.permission_slug', EventPermissions::READ)
                            ->whereNull('authority.revoked_at');
                    });
            });
        }
        $search = trim((string) $search);
        if ($search !== '') {
            $query->where(static function ($filter) use ($search): void {
                $filter->where('event.title', 'ilike', '%'.$search.'%')
                    ->orWhere('event.organiser_name', 'ilike', '%'.$search.'%');
            });
        }
        // Scope ownership/authority before search and ordering so counts and
        // future pagination cannot disclose another creator's records.
        $rows = $query->orderByDesc('event.updated_at')->orderBy('event.id')->get(['event.id']);
        $events = [];
        foreach ($rows as $row) {
            if (! $demoOnly) {
                $this->authorizer->assertCanRead($actorId, $organisationId, (string) $row->id);
            }
            $events[] = $this->present((string) $row->id);
        }
        return $events;
    }

    private function canManageDemoWorkflows(string $actorId): bool
    {
        return app()->environment(['local', 'testing'])
            && $this->identity->hasPermission($actorId, EventPermissions::DEMO_WORKFLOW_MANAGE);
    }

    private function assertDemoWorkflowAllowed(string $actorId): void
    {
        abort_unless($this->canManageDemoWorkflows($actorId), 403,
            'The local demo event workflow is unavailable or the Admin is not authorized.');
    }

    private function isCreatorScopedActor(string $actorId): bool
    {
        return $this->identity->hasPermission($actorId, EventPermissions::CREATE)
            && ! $this->identity->hasPermission($actorId, EventPermissions::REVIEW)
            && ! $this->identity->hasPermission($actorId, EventPermissions::PRICE_APPROVE)
            && ! $this->identity->hasPermission($actorId, EventPermissions::PUBLISH);
    }

    /** Log a count only; never guess or log a replacement creator. */
    private function reportUnverifiedCreators(string $organisationId): void
    {
        $rows = $this->db()->table('community_services.event_drafts')->where('organisation_id', $organisationId)
            ->get(['created_by']);
        $creatorIds = $rows->pluck('created_by')->filter()->map(static fn ($id): string => (string) $id)->unique()->values();
        $knownIds = $creatorIds->isEmpty() ? collect() : DB::connection('identity')->table('identity.users')
            ->whereIn('id', $creatorIds)->pluck('id')->map(static fn ($id): string => (string) $id)->flip();
        $unverifiedCount = $rows->filter(static fn (object $row): bool => $row->created_by === null
            || ! $knownIds->has((string) $row->created_by))->count();
        if ($unverifiedCount > 0) {
            Log::warning('Events drafts contain records with an unverified creator; creator-scoped lists exclude them.', [
                'organisation_id' => $organisationId,
                'unverified_creator_records' => $unverifiedCount,
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function present(string $eventId): array
    {
        $draft = $this->db()->table('community_services.event_drafts')->where('id', $eventId)->first();
        abort_if($draft === null, 404);
        $result = (array) $draft;
        $revision = $this->db()->table('community_services.event_draft_revisions')->where('event_id', $eventId)->first();
        if ($revision !== null) {
            $result = array_merge($result, (array) json_decode((string) $revision->content, true, 512, JSON_THROW_ON_ERROR));
            $result['workflow_state'] = $revision->workflow_state;
            $result['approval_workflow'] = $revision->approval_workflow;
            $result['submitted_version'] = $revision->submitted_version;
            $result['event_reviewer_id'] = $revision->event_reviewer_id;
            $result['reviewed_version'] = $revision->reviewed_version;
            $result['approver_id'] = $revision->approver_id;
            $result['approved_version'] = $revision->approved_version;
            $result['price_approver_id'] = $revision->price_approver_id;
            $result['price_approved_version'] = $revision->price_approved_version;
            $result['rejection_reason'] = $revision->rejection_reason;
            $result['status'] = $revision->workflow_state;
            $result['revision_pending'] = true;
            $categories = json_decode((string) $revision->categories, true, 512, JSON_THROW_ON_ERROR);
            $days = json_decode((string) $revision->scheduled_days, true, 512, JSON_THROW_ON_ERROR);
        } else {
            $result['status'] = $draft->workflow_state ?? 'draft';
            $result['sales_state'] = $draft->sales_state ?? 'not_published';
            $categories = $this->db()->table('community_services.event_draft_categories')
                ->where('event_id', $eventId)->orderBy('name')->get([
                    'id', 'name', 'capacity', 'price_minor', 'allocation_type', 'complimentary_quota', 'max_per_person',
                ])->map(static fn (object $category): array => (array) $category)->all();
            $days = $this->db()->table('community_services.event_days')->where('event_id', $eventId)
                ->orderBy('local_date')->get(['id', 'local_date', 'capacity'])->map(static fn ($day): array => [
                    'id' => (string) $day->id, 'local_date' => (string) $day->local_date,
                    'capacity' => $day->capacity === null ? null : (int) $day->capacity,
                ])->all();
        }
        $result['sponsors'] = is_string($result['sponsors'] ?? null) ? json_decode($result['sponsors'], true, 512, JSON_THROW_ON_ERROR) : ($result['sponsors'] ?? []);
        $result['gallery_image_urls'] = is_string($result['gallery_image_urls'] ?? null)
            ? json_decode($result['gallery_image_urls'], true, 512, JSON_THROW_ON_ERROR) : ($result['gallery_image_urls'] ?? []);
        $result['sales_state'] = $draft->sales_state ?? 'not_published';
        $result['published_snapshot'] = $draft->published_snapshot === null
            ? null
            : json_decode((string) $draft->published_snapshot, true, 512, JSON_THROW_ON_ERROR);
        // Preserve the existing in-process DTO shape (stdClass rows) while
        // JSON responses remain the same object array used by both apps.
        $result['categories'] = array_map(static fn (array $category): object => (object) $category, $categories);
        $result['scheduled_days'] = $days;
        $result['expiry_on'] = ($result['expires_at'] ?? null) === null ? null : (new DateTimeImmutable((string) $result['expires_at']))
            ->setTimezone(new DateTimeZone((string) $result['timezone']))->modify('-1 day')->format('Y-m-d');

        return $result;
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    private function validateDraft(array $input): array
    {
        $data = Validator::make($input, [
            'title' => ['required', 'string', 'max:200'],
            'image_url' => [
                'nullable', 'string', 'url', 'max:2048',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value)) {
                        return;
                    }
                    $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
                    if (! in_array($scheme, ['http', 'https'], true)) {
                        $fail('The event image URL must use HTTP or HTTPS.');
                    }
                },
            ],
            'event_category' => ['sometimes', 'nullable', 'string', 'in:community,music,sports,club_game,business,arts,family,other'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'lineup' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'gallery_image_urls' => ['sometimes', 'array', 'max:8'],
            'gallery_image_urls.*' => [
                'required', 'string', 'url', 'max:2048',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value)) {
                        return;
                    }
                    $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
                    if (! in_array($scheme, ['http', 'https'], true)) {
                        $fail('Event gallery image URLs must use HTTP or HTTPS.');
                    }
                },
            ],
            'event_format' => ['required', 'string', 'in:physical,online,hybrid'],
            'venue_name' => ['nullable', 'string', 'max:200', 'required_if:event_format,physical,hybrid', 'prohibited_unless:event_format,physical,hybrid'],
            'venue_city' => ['nullable', 'string', 'max:120', 'prohibited_unless:event_format,physical,hybrid'],
            'venue_address' => ['nullable', 'string', 'max:500', 'required_if:event_format,physical,hybrid', 'prohibited_unless:event_format,physical,hybrid'],
            'venue_country_code' => [
                'nullable', 'string', 'size:2', 'regex:/^[A-Z]{2}$/D',
                'required_if:event_format,physical,hybrid', 'prohibited_unless:event_format,physical,hybrid',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && ! EventVenueCountryCode::isValid($value)) {
                        $fail('The venue country must be a valid ISO 3166-1 alpha-2 code.');
                    }
                },
            ],
            'organiser_name' => ['required', 'string', 'max:200'],
            'sponsors' => ['present', 'array'], 'sponsors.*' => ['required', 'string', 'max:200'],
            'capacity' => ['required', 'integer', 'min:1'],
            'timezone' => ['required', 'timezone'],
            'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'],
            'expiry_on' => ['required', 'date_format:Y-m-d'],
            'ticketing_mode' => ['sometimes', 'required', 'in:single_day,full_event,separate_days'],
            'scheduled_days' => ['sometimes', 'array', 'max:60'],
            'scheduled_days.*' => ['required', 'date_format:Y-m-d', 'distinct'],
            'sales_start_at' => ['required', 'date'], 'sales_end_at' => ['required', 'date', 'after:sales_start_at'],
            'max_tickets_per_order' => ['required', 'integer', 'min:1'],
            'hold_duration_seconds' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'cancellation_policy' => ['required', 'string'], 'transfer_policy' => ['required', 'string'],
            'entry_policy' => ['required', 'string'],
            'categories' => ['required', 'array', 'min:1'],
            'categories.*.name' => ['required', 'string', 'max:120', 'distinct'],
            'categories.*.capacity' => ['required', 'integer', 'min:1'],
            'categories.*.allocation_type' => ['sometimes', 'string', 'in:paid,free,complimentary'],
            'categories.*.price_minor' => ['required', 'integer', 'min:0'],
            'categories.*.complimentary_quota' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'categories.*.max_per_person' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ])->validate();
        // Keep older clients/events compatible while allowing Customer discovery
        // to filter using organiser-selected event categories.
        $data['event_category'] = $data['event_category'] ?? 'other';
        $data['ticketing_mode'] = $data['ticketing_mode'] ?? 'single_day';
        $data['scheduled_days'] = $data['scheduled_days'] ?? [];
        $this->validateSchedule($data);
        if ($data['scheduled_days'] === []) {
            $data['scheduled_days'] = [(new DateTimeImmutable((string) $data['starts_at']))
                ->setTimezone(new DateTimeZone((string) $data['timezone']))->format('Y-m-d')];
        }
        $data['scheduled_days'] = array_values(array_unique($data['scheduled_days']));
        sort($data['scheduled_days']);
        $total = 0;
        foreach ($data['categories'] as &$category) {
            $category['allocation_type'] = $category['allocation_type'] ?? 'paid';
            $category['complimentary_quota'] = $category['complimentary_quota'] ?? null;
            $category['max_per_person'] = $category['max_per_person'] ?? null;
            $price = (int) $category['price_minor'];
            if ($category['allocation_type'] === 'paid' && $price < 1) {
                throw ValidationException::withMessages(['categories' => 'Paid categories require a positive price.']);
            }
            if ($category['allocation_type'] !== 'paid' && $price !== 0) {
                throw ValidationException::withMessages(['categories' => 'Free and complimentary categories must have zero price.']);
            }
            if ($category['allocation_type'] === 'complimentary') {
                $quota = $category['complimentary_quota'];
                if (! is_int($quota) || $quota > (int) $category['capacity']) {
                    throw ValidationException::withMessages(['categories' => 'Complimentary quota must be within category capacity.']);
                }
            } elseif ($category['complimentary_quota'] !== null) {
                throw ValidationException::withMessages(['categories' => 'Only complimentary categories may configure a separate quota.']);
            }
            if ($category['allocation_type'] !== 'paid' && (! is_int($category['max_per_person']) || $category['max_per_person'] < 1)) {
                throw ValidationException::withMessages(['categories' => 'Free allocations require an explicit per-person limit.']);
            }
            if ($category['allocation_type'] === 'paid' && $category['max_per_person'] !== null) {
                throw ValidationException::withMessages(['categories' => 'Per-person free registration limits apply only to free allocations.']);
            }
            $total += (int) $category['capacity'];
        }
        unset($category);
        if ($total > (int) $data['capacity']) {
            throw ValidationException::withMessages(['categories' => 'Category capacity exceeds event capacity.']);
        }

        return $data;
    }

    /** @param array<string, mixed> $data */
    private function validateSchedule(array $data): void
    {
        $instants = [];
        foreach (['starts_at', 'ends_at', 'sales_start_at', 'sales_end_at'] as $field) {
            $instants[$field] = $this->parseEventInstant($data[$field], (string) $data['timezone'], $field);
        }

        $errors = [];
        if ($instants['ends_at'] <= $instants['starts_at']) {
            $errors['ends_at'] = 'The event end must be later than its start.';
        }
        if ($instants['sales_start_at'] >= $instants['sales_end_at']) {
            $errors['sales_end_at'] = 'The sales window must end after it starts.';
        }
        if ($instants['sales_end_at'] >= $instants['starts_at']) {
            $errors['sales_end_at'] = 'Ticket sales must end before the event starts.';
        }
        $zone = new DateTimeZone((string) $data['timezone']);
        $startDay = $instants['starts_at']->setTimezone($zone)->format('Y-m-d');
        $endDay = $instants['ends_at']->setTimezone($zone)->format('Y-m-d');
        $days = $data['scheduled_days'] === [] ? [$startDay] : array_values(array_unique($data['scheduled_days']));
        sort($days);
        if (($days[0] ?? null) !== $startDay || end($days) !== $endDay) {
            $errors['scheduled_days'] = 'Scheduled event days must include the local start and final event dates.';
        }
        if (count($days) > 1 && ! in_array($data['ticketing_mode'] ?? 'single_day', ['full_event', 'separate_days'], true)) {
            $errors['ticketing_mode'] = 'Choose one ticketing mode for a multi-day event.';
        }
        if (count($days) === 1 && ($data['ticketing_mode'] ?? 'single_day') !== 'single_day') {
            $errors['ticketing_mode'] = 'Use the existing single-day ticketing mode for a one-day event.';
        }
        $expiry = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $data['expiry_on'], $zone);
        if ($expiry === false || $expiry->format('Y-m-d') !== $data['expiry_on']) {
            $errors['expiry_on'] = 'Choose a valid expiry date in the event time zone.';
        } elseif ($expiry->format('Y-m-d') < end($days)) {
            $errors['expiry_on'] = 'The expiry date must be on or after the final scheduled event day.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function parseEventInstant(mixed $value, string $timezone, string $field): DateTimeImmutable
    {
        $match = [];
        $pattern = '/^(?<wall>\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2})(?:\.(?<fraction>\d{1,6}))?(?<offset>Z|[+-]\d{2}:\d{2})$/D';
        if (! is_string($value) || preg_match($pattern, $value, $match) !== 1) {
            throw ValidationException::withMessages([
                $field => 'Use an ISO 8601 timestamp with an explicit UTC offset and the selected event time zone.',
            ]);
        }

        $fraction = $match['fraction'];
        $hasFraction = $fraction !== '';
        $fraction = str_pad($fraction, 6, '0');

        try {
            $zone = new DateTimeZone($timezone);
            $offset = $match['offset'] === 'Z' ? '+00:00' : $match['offset'];
            $dateText = $match['wall'].($hasFraction ? '.'.$fraction : '').$offset;
            $format = $hasFraction ? '!Y-m-d\\TH:i:s.uP' : '!Y-m-d\\TH:i:sP';
            $instant = DateTimeImmutable::createFromFormat($format, $dateText);
            $parseErrors = DateTimeImmutable::getLastErrors();
        } catch (\Throwable) {
            $instant = false;
            $parseErrors = ['warning_count' => 1, 'error_count' => 1];
            $zone = null;
        }

        if ($instant === false || $zone === null || ($parseErrors !== false && ($parseErrors['warning_count'] > 0 || $parseErrors['error_count'] > 0))) {
            throw ValidationException::withMessages([$field => 'The event time is not a valid local time.']);
        }

        $local = $instant->setTimezone($zone);
        $expectedLocal = $match['wall'].($hasFraction ? '.'.$fraction : '');
        $actualLocal = $local->format($hasFraction ? 'Y-m-d\\TH:i:s.u' : 'Y-m-d\\TH:i:s');
        if ($actualLocal !== $expectedLocal || $local->getOffset() !== $instant->getOffset()) {
            throw ValidationException::withMessages([$field => 'The timestamp offset does not match the selected event time zone.']);
        }

        if ($this->isAmbiguousLocalTime($match['wall'], $instant, $zone)) {
            throw ValidationException::withMessages([$field => 'This local time is ambiguous because of a daylight-saving change. Choose a different time.']);
        }

        return $instant;
    }

    private function isAmbiguousLocalTime(string $wallTime, DateTimeImmutable $instant, DateTimeZone $zone): bool
    {
        $wall = DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i:s', $wallTime, new DateTimeZone('UTC'));
        if ($wall === false) {
            return false;
        }

        $transitions = $zone->getTransitions($instant->getTimestamp() - 172800, $instant->getTimestamp() + 172800);
        if (! is_array($transitions)) {
            return false;
        }

        $wallTimestamp = $wall->getTimestamp();
        for ($index = 1; $index < count($transitions); $index++) {
            $previousOffset = (int) $transitions[$index - 1]['offset'];
            $nextOffset = (int) $transitions[$index]['offset'];
            if ($nextOffset >= $previousOffset) {
                continue;
            }

            $repeatedStart = (int) $transitions[$index]['ts'] + $nextOffset;
            $repeatedEnd = (int) $transitions[$index]['ts'] + $previousOffset;
            if ($wallTimestamp >= $repeatedStart && $wallTimestamp < $repeatedEnd) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function fields(array $data, bool $preserveCurrency = false): array
    {
        unset($data['categories']);
        unset($data['scheduled_days']);
        $expiry = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $data['expiry_on'], new DateTimeZone((string) $data['timezone']));
        $data['expires_at'] = $expiry->modify('+1 day')->setTimezone(new DateTimeZone('UTC'));
        $data['expiry_review_required'] = false;
        $data['schedule_review_required'] = false;
        unset($data['expiry_on']);
        if (($data['event_format'] ?? null) === 'online') {
            $data['venue_name'] = null;
            $data['venue_city'] = null;
            $data['venue_address'] = null;
            $data['venue_country_code'] = null;
        }
        // Currency is assigned through the Finance/platform control path, not by an organiser draft.
        if ($preserveCurrency) {
            unset($data['currency_code']);
        } else {
            $data['currency_code'] = null;
        }
        $data['sponsors'] = json_encode($data['sponsors'], JSON_THROW_ON_ERROR);
        $data['gallery_image_urls'] = json_encode($data['gallery_image_urls'] ?? [], JSON_THROW_ON_ERROR);

        return $data;
    }

    /** @param list<string> $days */
    private function syncEventDays(string $eventId, array $days): void
    {
        $db = $this->db();
        $eventCapacity = (int) $db->table('community_services.event_drafts')->where('id',$eventId)->value('capacity');
        $existing = $db->table('community_services.event_days')->where('event_id', $eventId)->pluck('local_date')->map(static fn ($date): string => (string) $date)->all();
        $days = $days === [] ? $existing : $days;
        foreach ($days as $day) {
            $db->table('community_services.event_days')->insertOrIgnore([
                'id' => (string) Uuid::uuid7(), 'event_id' => $eventId, 'local_date' => $day,
                'capacity' => $eventCapacity, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $db->table('community_services.event_days')->where('event_id',$eventId)->update(['capacity'=>$eventCapacity,'updated_at'=>now()]);
        if (array_diff($existing, $days) !== []) {
            $issued = $db->table('community_services.event_tickets as ticket')->join('community_services.event_ticket_days as ticket_day', 'ticket_day.ticket_id', '=', 'ticket.id')
                ->join('community_services.event_days as day', 'day.id', '=', 'ticket_day.event_day_id')->where('ticket.event_id', $eventId)
                ->whereNotIn('day.local_date', $days)->exists();
            abort_if($issued, 409, 'A scheduled date already has an issued ticket. Ticketed schedules cannot be removed.');
            $db->table('community_services.event_days')->where('event_id', $eventId)->whereNotIn('local_date', $days)->delete();
        }
    }

    /** @param array<int, array<string, mixed>> $categories */
    private function insertCategories(string $eventId, array $categories): void
    {
        foreach ($categories as $category) {
            $this->db()->table('community_services.event_draft_categories')->insert([
                'id' => (string) Uuid::uuid7(), 'event_id' => $eventId, 'name' => $category['name'],
                'capacity' => $category['capacity'], 'price_minor' => $category['price_minor'],
                'allocation_type' => $category['allocation_type'] ?? 'paid',
                'complimentary_quota' => $category['complimentary_quota'] ?? null,
                'max_per_person' => $category['max_per_person'] ?? null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** @param array<int, array<string, mixed>> $categories */
    private function syncCategories(string $eventId, array $categories): void
    {
        $db = $this->db();
        $existing = $db->table('community_services.event_draft_categories')
            ->where('event_id', $eventId)->lockForUpdate()->get()->keyBy('name');
        $retainedIds = [];
        foreach ($categories as $category) {
            $prior = $existing->get($category['name']);
            if ($prior === null) {
                $this->insertCategories($eventId, [$category]);

                continue;
            }
            $activeHolds = $db->table('community_services.event_inventory_holds')
                ->where('event_id', $eventId)->where('category_id', $prior->id)
                ->where('status', 'held')->where('expires_at', '>', now())->sum('quantity');
            if ((int) $category['capacity'] < (int) $prior->issued_quantity + (int) $activeHolds) {
                throw ValidationException::withMessages([
                    'categories' => 'Category capacity cannot be lower than issued tickets plus active holds.',
                ]);
            }
            $db->table('community_services.event_draft_categories')->where('id', $prior->id)->update([
                'capacity' => $category['capacity'], 'price_minor' => $category['price_minor'],
                'allocation_type' => $category['allocation_type'] ?? 'paid',
                'complimentary_quota' => $category['complimentary_quota'] ?? null,
                'max_per_person' => $category['max_per_person'] ?? null, 'updated_at' => now(),
            ]);
            $retainedIds[] = $prior->id;
        }

        foreach ($existing as $prior) {
            if (in_array($prior->id, $retainedIds, true)) {
                continue;
            }
            $activeHolds = $db->table('community_services.event_inventory_holds')
                ->where('event_id', $eventId)->where('category_id', $prior->id)
                ->where('status', 'held')->where('expires_at', '>', now())->exists();
            abort_if((int) $prior->issued_quantity > 0 || $activeHolds, 422,
                'A category with issued tickets or active holds cannot be removed.');
            $db->table('community_services.event_draft_categories')->where('id', $prior->id)->delete();
        }
    }

    private function shortenHoldsForEarlierEventStart(string $eventId, DateTimeImmutable $newStart): void
    {
        $db = $this->db();
        $now = now()->toImmutable();
        $holds = $db->table('community_services.event_inventory_holds')->where('event_id', $eventId)
            ->where('status', 'held')->where('expires_at', '>', $newStart)->lockForUpdate()->get(['id']);
        foreach ($holds as $hold) {
            $db->table('community_services.event_inventory_holds')->where('id', $hold->id)->update([
                'expires_at' => $newStart,
                'status' => $newStart <= $now ? 'expired' : 'held',
                'updated_at' => $now,
            ]);
        }
    }

    /** @param array<int, string> $actorIds */
    private function recordVersionContributors(string $eventId, int $version, array $actorIds): void
    {
        foreach (array_unique($actorIds) as $actorId) {
            $this->db()->table('community_services.event_draft_version_contributors')->insertOrIgnore([
                'id' => (string) Uuid::uuid7(), 'event_id' => $eventId,
                'version' => $version, 'actor_id' => $actorId, 'created_at' => now(),
            ]);
        }
    }

    private function audit(string $eventId, string $actorId, string $action, int $version): void
    {
        $auditId = (string) Uuid::uuid7();
        $this->db()->table('community_services.event_draft_audit')->insert([
            'id' => $auditId, 'event_id' => $eventId, 'actor_id' => $actorId,
            'action' => $action, 'version' => $version, 'created_at' => now(),
        ]);
        $this->db()->afterCommit(static function () use ($auditId, $eventId, $actorId, $action, $version): void {
            app(AuditServiceInterface::class)->record(new AuditEventData(
                action: 'events.draft_'.$action,
                actorType: 'user',
                resourceType: 'event_draft',
                correlationId: $auditId,
                outcome: 'success',
                actorId: $actorId,
                resourceId: $eventId,
                afterState: ['version' => $version],
            ));
        });
    }
}
