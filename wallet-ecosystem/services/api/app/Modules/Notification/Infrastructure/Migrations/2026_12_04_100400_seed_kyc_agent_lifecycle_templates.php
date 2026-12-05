<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    protected $connection = 'notification';

    public function up(): void
    {
        $templates = [
            ['kyc.case.approved', 'Identity check approved', 'Your identity verification is approved. Reference: {{case_id}}.', ['case_id' => 'KYC case reference']],
            ['kyc.case.rejected', 'Identity check needs attention', 'Your identity verification was not approved. Review the status in OleKard. Reference: {{case_id}}.', ['case_id' => 'KYC case reference']],
            ['kyc.case.info_requested', 'More identity information needed', 'Please open OleKard to review the information requested for your identity verification. Reference: {{case_id}}.', ['case_id' => 'KYC case reference']],
            ['agent.application.approved', 'Agent application approved', 'Your agent application has been approved. Reference: {{agent_id}}.', ['agent_id' => 'Agent reference']],
            ['agent.application.rejected', 'Agent application update', 'Your agent application was not approved. Open OleKard or contact support for details. Reference: {{application_id}}.', ['application_id' => 'Application reference']],
            ['agent.status.suspended', 'Agent account status changed', 'Your agent account is suspended. Contact OleKard support for assistance. Reference: {{agent_id}}.', ['agent_id' => 'Agent reference']],
            ['agent.status.reactivated', 'Agent account reactivated', 'Your agent account is active again. Reference: {{agent_id}}.', ['agent_id' => 'Agent reference']],
        ];

        foreach ($templates as [$key, $subject, $body, $variables]) {
            DB::connection('notification')->table('notification.notification_templates')->insertOrIgnore([
                'id' => (string) Str::orderedUuid(),
                'key' => $key,
                'category' => 'operational',
                'subject_template' => $subject,
                'body_template' => $body,
                'supported_channels' => json_encode(['in_app', 'push', 'sms', 'email'], JSON_THROW_ON_ERROR),
                'variables' => json_encode($variables, JSON_THROW_ON_ERROR),
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::connection('notification')->table('notification.notification_templates')
            ->whereIn('key', ['kyc.case.approved', 'kyc.case.rejected', 'kyc.case.info_requested', 'agent.application.approved', 'agent.application.rejected', 'agent.status.suspended', 'agent.status.reactivated'])
            ->delete();
    }
};
