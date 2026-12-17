<?php

declare(strict_types=1);

namespace App\Modules\Notification\Infrastructure\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notification\Application\Services\AdminNotificationService;
use App\Modules\Notification\Application\Services\NotificationRuleService;
use App\Modules\Notification\Application\Services\MailpitInboxService;
use App\Modules\Identity\Domain\Contracts\IdentityModuleContract;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;

final class AdminNotificationController extends Controller
{
    public function __construct(
        private readonly AdminNotificationService $service,
        private readonly IdentityModuleContract $identity,
    ) {}

    public function templates(): JsonResponse
    {
        return response()->json(['data' => $this->service->templates()]);
    }

    public function edit(Request $request): JsonResponse
    {
        $input = $request->validate(['id' => 'required|uuid', 'revision' => 'required|integer|min:1', 'subject_template' => 'required|string|max:500', 'body_template' => 'required|string|max:20000', 'language' => ['nullable', 'string', 'max:35', 'regex:/^[a-zA-Z]{2,8}(-[a-zA-Z0-9]{1,8})*$/']]);

        return response()->json(['data' => $this->service->edit($input, $this->actor($request), $this->correlation($request))]);
    }

    public function preview(Request $request): JsonResponse
    {
        $input = $request->validate(['subject_template' => 'required|string|max:500', 'body_template' => 'required|string|max:20000', 'variables' => 'sometimes|array|max:50', 'variables.*' => 'nullable|string|max:2000']);

        return response()->json(['data' => $this->service->preview($input)]);
    }

    public function test(Request $request): JsonResponse
    {
        $input = $request->validate(['id' => 'required|uuid', 'request_id' => 'required|uuid', 'variables' => 'sometimes|array|max:50', 'variables.*' => 'nullable|string|max:2000']);

        return response()->json(['data' => $this->service->test($input, $this->actor($request), $this->correlation($request))], 202);
    }

    public function log(Request $request): JsonResponse
    {
        $input = $request->validate(['channel' => 'sometimes|in:email,sms,push,in_app,system', 'status' => 'sometimes|in:sent,failed,bounced,queued,delivered,permanently_failed', 'from' => 'sometimes|date_format:Y-m-d', 'to' => ['sometimes', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])], 'page' => 'sometimes|integer|min:1|max:100000']);
        $actorId = (string) $request->attributes->get('identity.user_id', '');
        $canViewMessageContent = $actorId !== '' && (
            $this->identity->hasPermission($actorId, 'admin.read')
            || $this->identity->hasPermission($actorId, 'adminapp.*')
            || $this->identity->hasPermission($actorId, '*')
        );

        return response()->json($this->service->log($input, $canViewMessageContent));
    }

    public function mailpitMessages(Request $request, MailpitInboxService $mailpit): JsonResponse
    {
        abort_unless($request->attributes->get('identity.actor_type') === 'ADMIN', 403);
        $input = $request->validate([
            'page' => 'sometimes|integer|min:1|max:100000',
            'per_page' => 'sometimes|integer|min:1|max:50',
            'q' => 'sometimes|string|max:200',
        ]);

        try {
            $result = $mailpit->messages(
                (int) ($input['page'] ?? 1),
                (int) ($input['per_page'] ?? 20),
                $input['q'] ?? null,
            );

            return response()->json([
                'success' => true,
                'data' => $result['data'],
                'error' => null,
                'correlation_id' => $this->correlation($request),
                'meta' => $result['meta'],
            ]);
        } catch (ConnectionException|RequestException $exception) {
            report($exception);

            return response()->json(['success' => false, 'data' => null, 'error' => [
                'code' => 'MAILPIT_UNAVAILABLE',
                'message' => 'Mailpit is unavailable. Start the local Mailpit service and retry.',
                'details' => [],
            ], 'correlation_id' => $this->correlation($request), 'meta' => null], 503);
        }
    }

    public function mailpitMessage(Request $request, string $id, MailpitInboxService $mailpit): JsonResponse
    {
        abort_unless($request->attributes->get('identity.actor_type') === 'ADMIN', 403);
        abort_if($id === '' || strlen($id) > 512, 404);

        try {
            return response()->json([
                'success' => true,
                'data' => $mailpit->message($id),
                'error' => null,
                'correlation_id' => $this->correlation($request),
                'meta' => null,
            ]);
        } catch (ConnectionException|RequestException $exception) {
            report($exception);

            return response()->json(['success' => false, 'data' => null, 'error' => [
                'code' => 'MAILPIT_UNAVAILABLE',
                'message' => 'Mailpit is unavailable. Start the local Mailpit service and retry.',
                'details' => [],
            ], 'correlation_id' => $this->correlation($request), 'meta' => null], 503);
        }
    }

    public function retry(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->service->retry($id, $this->actor($request), $this->correlation($request))], 202);
    }

    public function rules(NotificationRuleService $rules): JsonResponse
    {
        return response()->json(['data' => $rules->listing()]);
    }

    public function updateRule(Request $request): JsonResponse
    {
        $input = $request->validate(['template_id' => 'required|uuid', 'channel' => 'required|in:email,sms,push,in_app', 'enabled' => 'required|boolean', 'revision' => 'required|integer|min:0']);

        return response()->json(['data' => $this->service->updateRule($input, $this->actor($request), $this->correlation($request))]);
    }

    private function actor(Request $request): string
    {
        $id = $request->attributes->get('identity.user_id');
        abort_unless(is_string($id) && Uuid::isValid($id), 401);

        return $id;
    }

    private function correlation(Request $request): string
    {
        $id = $request->header('X-Correlation-ID');

        return is_string($id) && Uuid::isValid($id) ? $id : (string) Uuid::uuid7();
    }
}
