<?php
require __DIR__.'/vendor/autoload.php';
$app=require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=Illuminate\Support\Facades\DB::connection('platform');
$rows=$db->select("SELECT n.nspname schema_name,c.relname table_name, c.reltuples::bigint estimate FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE c.relkind='r' AND n.nspname NOT LIKE 'pg_%' AND n.nspname <> 'information_schema' ORDER BY 1,2");
foreach($rows as $r){ echo $r->schema_name.'.'.$r->table_name.' ~'.$r->estimate.PHP_EOL; }
