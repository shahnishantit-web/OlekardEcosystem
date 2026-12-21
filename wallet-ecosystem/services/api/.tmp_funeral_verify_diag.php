<?php
require __DIR__.'/vendor/autoload.php'; $app=require __DIR__.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$cs=Illuminate\Support\Facades\DB::connection('community_services'); $id=Illuminate\Support\Facades\DB::connection('identity');
$communityId='01a287c7-c450-706e-a21a-eef4a3654f9c'; $reviewerId='c3243545-4ea5-5f39-965f-6689ec9aa03d'; $customerId='a33937fe-e494-4fea-b988-73f1c47d89da';
$community=$cs->table('community_services.funeral_communities')->where('id',$communityId)->first(['id','organisation_id','created_by','display_name']);
$reviewer=$id->table('identity.users')->where('id',$reviewerId)->first(['id','email','status','actor_type']);
$reviewerOrgMembership=$cs->table('community_services.funeral_organisation_memberships')->where('organisation_id',$community->organisation_id)->where('user_id',$reviewerId)->first(['membership_type','status']);
$communityStaff=$cs->table('community_services.funeral_community_staff')->where('community_id',$communityId)->where('actor_id',$reviewerId)->first(['role','status']);
$customer=$id->table('identity.users')->where('id',$customerId)->first(['id','status','actor_type']);
$customerProfile=$id->table('identity.customer_users')->where('identity_user_id',$customerId)->first(['status']);
$customerOrgMembership=$cs->table('community_services.funeral_organisation_memberships')->where('organisation_id',$community->organisation_id)->where('user_id',$customerId)->first(['membership_type','status']);
$representative=$cs->table('community_services.funeral_representatives')->where('actor_id',$customerId)->get(['id','household_id','status','evidence_reference','verified_by']);
$permissions=app(App\Modules\Identity\Domain\Services\PermissionResolverService::class)->resolveAllForActor($reviewerId,'ADMIN');
echo json_encode(['community'=>$community,'reviewer'=>$reviewer,'reviewer_org_membership'=>$reviewerOrgMembership,'reviewer_community_staff'=>$communityStaff,'reviewer_has_review_permission'=>in_array('community.funeral.review',$permissions,true),'customer'=>$customer,'customer_profile'=>$customerProfile,'customer_org_membership'=>$customerOrgMembership,'customer_representative_rows'=>$representative],JSON_PRETTY_PRINT),PHP_EOL;
