<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection='platform';
    public function up():void
    {
        $schema=Schema::connection('community_services');
        foreach(['settlement_evidence_reference'=>fn(Blueprint $table)=>$table->string('settlement_evidence_reference',500)->nullable(),'settled_by'=>fn(Blueprint $table)=>$table->uuid('settled_by')->nullable(),'settled_at'=>fn(Blueprint $table)=>$table->timestampTz('settled_at')->nullable()] as $column=>$definition){if(!$schema->hasColumn('community_services.funeral_case_payouts',$column))$schema->table('community_services.funeral_case_payouts',$definition);}
    }
    public function down():void
    {
        $schema=Schema::connection('community_services');foreach(['settlement_evidence_reference','settled_by','settled_at'] as $column){if($schema->hasColumn('community_services.funeral_case_payouts',$column))$schema->table('community_services.funeral_case_payouts',fn(Blueprint $table)=>$table->dropColumn($column));}
    }
};
