<?php

declare(strict_types=1);

namespace App\Modules\CommunityFuneral\Application\Jobs;

use App\Modules\Notification\Application\Services\NotificationService;
use App\Modules\Notification\Domain\DTO\CreateNotificationCommand;
use App\Modules\Notification\Domain\Enums\NotificationCategory;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

final class DispatchFuneralCaseNotice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public int $tries=5;
    public function __construct(private readonly string $deliveryId){}

    public function handle(NotificationService $notifications):void
    {
        $db=DB::connection('community_services');
        $delivery=$db->table('community_services.funeral_case_notification_deliveries')->where('id',$this->deliveryId)->first();
        if(!$delivery||$delivery->status==='delivered')return;
        $case=$db->table('community_services.funeral_cases as c')->join('community_services.funeral_communities as m','m.id','=','c.community_id')
            ->where('c.id',$delivery->case_id)->where('c.status','open_for_contributions')->first(['c.id','c.summary','m.display_name as community_name']);
        if(!$case)return;
        $db->table('community_services.funeral_case_notification_deliveries')->where('id',$this->deliveryId)->increment('attempts',1,['updated_at'=>now()]);
        $notifications->createFromEvent(new CreateNotificationCommand(
            sourceEventId:(string)$delivery->id,sourceEventType:'funeral.case.published',notificationType:'funeral.case.opened',
            category:NotificationCategory::Operational,mandatory:false,recipientId:(string)$delivery->recipient_actor_id,
            variables:['summary'=>(string)$case->summary,'community_name'=>(string)$case->community_name],
            correlationId:(string)$delivery->case_id,deepLink:'/services/funeral?case_id='.$delivery->case_id,
        ));
        $db->table('community_services.funeral_case_notification_deliveries')->where('id',$this->deliveryId)->update(['status'=>'delivered','delivered_at'=>now(),'updated_at'=>now()]);
    }
}
