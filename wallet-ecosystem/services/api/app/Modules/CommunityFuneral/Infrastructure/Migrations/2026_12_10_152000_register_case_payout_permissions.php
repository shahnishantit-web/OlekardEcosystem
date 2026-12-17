<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    protected $connection='platform';

    public function up():void
    {
        $identity=DB::connection('identity');
        foreach(['community.funeral.payout.request','community.funeral.payout.approve'] as $slug){
            $identity->table('identity.permissions')->insertOrIgnore(['id'=>(string)Str::uuid7(),'slug'=>$slug,'display_name'=>Str::headline(str_replace('.',' ',$slug)),'module'=>'community','is_system_permission'=>true,'created_at'=>now(),'updated_at'=>now()]);
            $roleId=$identity->table('identity.roles')->where('slug','admin')->whereNull('deleted_at')->value('id');
            $permissionId=$identity->table('identity.permissions')->where('slug',$slug)->value('id');
            if($roleId&&$permissionId)$identity->table('identity.role_permissions')->insertOrIgnore(['id'=>(string)Str::uuid7(),'role_id'=>$roleId,'permission_id'=>$permissionId,'created_at'=>now()]);
        }
    }

    public function down():void
    {
        // Permission catalogue entries may be referenced by existing role bindings; keep them on rollback.
    }
};
