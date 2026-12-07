<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'community_services';

    public function up(): void
    {
        $schema = Schema::connection('community_services');
        $schema->table('community_services.event_drafts', static function (Blueprint $table) use ($schema): void {
            if (! $schema->hasColumn('community_services.event_drafts', 'expires_at')) $table->timestampTz('expires_at')->nullable()->index();
            if (! $schema->hasColumn('community_services.event_drafts', 'expiry_review_required')) $table->boolean('expiry_review_required')->default(true);
            if (! $schema->hasColumn('community_services.event_drafts', 'ticketing_mode')) $table->string('ticketing_mode', 20)->default('single_day');
            if (! $schema->hasColumn('community_services.event_drafts', 'schedule_review_required')) $table->boolean('schedule_review_required')->default(true);
        });
        if (! $schema->hasTable('community_services.event_days')) {
            $schema->create('community_services.event_days', static function (Blueprint $table): void {
                $table->uuid('id')->primary(); $table->uuid('event_id'); $table->date('local_date');
                $table->unsignedInteger('capacity')->nullable(); $table->timestampsTz();
                $table->unique(['event_id', 'local_date'], 'event_days_event_date_unique');
                $table->foreign('event_id')->references('id')->on('community_services.event_drafts')->restrictOnDelete();
            });
        }
        DB::connection('community_services')->statement('CREATE UNIQUE INDEX IF NOT EXISTS event_days_id_event_unique ON community_services.event_days(id,event_id)');
        DB::connection('community_services')->statement('CREATE UNIQUE INDEX IF NOT EXISTS event_tickets_id_event_unique ON community_services.event_tickets(id,event_id)');
        if (! $schema->hasColumn('community_services.event_free_registrations', 'event_day_ids')) {
            $schema->table('community_services.event_free_registrations', static fn (Blueprint $table) => $table->jsonb('event_day_ids')->nullable());
        }
        if (! $schema->hasColumn('community_services.event_free_registrations', 'ticketing_mode_snapshot')) {
            $schema->table('community_services.event_free_registrations', static fn (Blueprint $table) => $table->string('ticketing_mode_snapshot',20)->nullable());
        }
        if (! $schema->hasTable('community_services.event_ticket_days')) {
            $schema->create('community_services.event_ticket_days', static function (Blueprint $table): void {
                $table->uuid('ticket_id'); $table->uuid('event_id'); $table->uuid('event_day_id');
                $table->timestampTz('created_at');
                $table->primary(['ticket_id', 'event_day_id'], 'event_ticket_days_pk');
                $table->foreign(['ticket_id', 'event_id'], 'event_ticket_days_ticket_event_fk')->references(['id', 'event_id'])->on('community_services.event_tickets')->restrictOnDelete();
                $table->foreign(['event_day_id', 'event_id'])->references(['id', 'event_id'])->on('community_services.event_days')->restrictOnDelete();
            });
        }
        if (! $schema->hasColumn('community_services.event_attendance', 'event_day_id')) {
            $schema->table('community_services.event_attendance', static function (Blueprint $table): void {
                $table->uuid('event_day_id')->nullable();
            });
            DB::connection('community_services')->statement('ALTER TABLE community_services.event_attendance DROP CONSTRAINT IF EXISTS event_attendance_ticket_id_unique');
        }
        if ($schema->hasTable('community_services.event_attendance')) {
            DB::connection('community_services')->statement('ALTER TABLE community_services.event_attendance DROP CONSTRAINT IF EXISTS event_attendance_ticket_id_unique');
            DB::connection('community_services')->statement('CREATE UNIQUE INDEX IF NOT EXISTS event_attendance_ticket_day_unique ON community_services.event_attendance(ticket_id, event_day_id)');
            DB::connection('community_services')->statement('CREATE INDEX IF NOT EXISTS event_attendance_day_idx ON community_services.event_attendance(event_day_id)');
            DB::connection('community_services')->statement('ALTER TABLE community_services.event_attendance DROP CONSTRAINT IF EXISTS event_attendance_event_day_fk');
            DB::connection('community_services')->statement('ALTER TABLE community_services.event_attendance ADD CONSTRAINT event_attendance_event_day_fk FOREIGN KEY (event_day_id,event_id) REFERENCES community_services.event_days(id,event_id) ON DELETE RESTRICT');
        }
        if ($schema->hasTable('community_services.event_attendance_audit')
            && ! $schema->hasColumn('community_services.event_attendance_audit', 'event_day_id')) {
            $schema->table('community_services.event_attendance_audit', static fn (Blueprint $table) => $table->uuid('event_day_id')->nullable());
        }
        if (! $schema->hasColumn('community_services.event_inventory_holds', 'event_day_ids')) {
            $schema->table('community_services.event_inventory_holds', static function (Blueprint $table): void {
                $table->jsonb('event_day_ids')->nullable(); $table->jsonb('event_day_quantities')->nullable();
            });
        } elseif (! $schema->hasColumn('community_services.event_inventory_holds', 'event_day_quantities')) {
            $schema->table('community_services.event_inventory_holds', static fn (Blueprint $table) => $table->jsonb('event_day_quantities')->nullable());
        }

        // Backfill only events whose local start/end resolve to one unambiguous calendar day.
        // Multi-day legacy schedules require Admin review because the old interval did not record non-consecutive dates.
        $events = DB::connection('community_services')->table('community_services.event_drafts')->get(['id', 'starts_at', 'ends_at', 'timezone']);
        foreach ($events as $event) {
            try {
                $zone = new DateTimeZone((string) $event->timezone);
                $startDay = (new DateTimeImmutable((string) $event->starts_at))->setTimezone($zone)->format('Y-m-d');
                $endDay = (new DateTimeImmutable((string) $event->ends_at))->setTimezone($zone)->format('Y-m-d');
                if ($startDay === $endDay) {
                    DB::connection('community_services')->table('community_services.event_drafts')->where('id', $event->id)->update([
                        'expires_at' => (new DateTimeImmutable($endDay.' 00:00:00', $zone))->modify('+1 day')->setTimezone(new DateTimeZone('UTC')),
                        'expiry_review_required' => false, 'schedule_review_required' => false,
                    ]);
                    $dayId = DB::connection('community_services')->table('community_services.event_days')->where('event_id',$event->id)->where('local_date',$startDay)->value('id');
                    if ($dayId === null) $dayId = (string) Illuminate\Support\Str::uuid();
                    DB::connection('community_services')->table('community_services.event_days')->insertOrIgnore([
                        'id' => $dayId, 'event_id' => $event->id, 'local_date' => $startDay,
                        'capacity' => DB::connection('community_services')->table('community_services.event_drafts')->where('id',$event->id)->value('capacity'),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $tickets = DB::connection('community_services')->table('community_services.event_tickets')->where('event_id',$event->id)->get(['id']);
                    foreach ($tickets as $ticket) DB::connection('community_services')->table('community_services.event_ticket_days')->insertOrIgnore(['ticket_id'=>$ticket->id,'event_id'=>$event->id,'event_day_id'=>$dayId,'created_at'=>now()]);
                } else {
                    $cutoff = (new DateTimeImmutable($endDay.' 00:00:00', $zone))->modify('+1 day')->setTimezone(new DateTimeZone('UTC'));
                    DB::connection('community_services')->table('community_services.event_drafts')->where('id', $event->id)->update([
                        'expires_at' => $cutoff, 'expiry_review_required' => false, 'schedule_review_required' => true,
                    ]);
                }
            } catch (Throwable) {
                DB::connection('community_services')->table('community_services.event_drafts')->where('id', $event->id)->update([
                    'expiry_review_required' => true, 'schedule_review_required' => true,
                ]);
            }
        }
        DB::connection('community_services')->statement(<<<'SQL'
            UPDATE community_services.event_attendance AS attendance
            SET event_day_id = ticket_day.event_day_id
            FROM community_services.event_ticket_days AS ticket_day
            WHERE attendance.ticket_id = ticket_day.ticket_id
              AND attendance.event_day_id IS NULL
              AND (SELECT COUNT(*) FROM community_services.event_ticket_days AS all_days WHERE all_days.ticket_id=attendance.ticket_id)=1
            SQL);
        DB::connection('community_services')->statement('DROP INDEX IF EXISTS community_services.event_ticket_free_registration_uq');
    }

    public function down(): void
    {
        $schema = Schema::connection('community_services');
        $schema->dropIfExists('community_services.event_ticket_days');
        $schema->dropIfExists('community_services.event_days');
        if ($schema->hasColumn('community_services.event_drafts', 'expires_at')) $schema->table('community_services.event_drafts', static fn (Blueprint $table) => $table->dropColumn(['expires_at', 'expiry_review_required', 'ticketing_mode', 'schedule_review_required']));
        if ($schema->hasColumn('community_services.event_attendance', 'event_day_id')) $schema->table('community_services.event_attendance', static fn (Blueprint $table) => $table->dropColumn('event_day_id'));
        if ($schema->hasColumn('community_services.event_inventory_holds', 'event_day_ids')) $schema->table('community_services.event_inventory_holds', static fn (Blueprint $table) => $table->dropColumn(['event_day_ids','event_day_quantities']));
        if ($schema->hasColumn('community_services.event_free_registrations', 'event_day_ids')) $schema->table('community_services.event_free_registrations', static fn (Blueprint $table) => $table->dropColumn(['event_day_ids','ticketing_mode_snapshot']));
    }
};
