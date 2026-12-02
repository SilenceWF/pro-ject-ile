<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Services\Audit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditTest extends TestCase
{
    public function test_chain_stays_intact_and_rows_cannot_change(): void
    {
        $this->installDemo();
        $project = $this->project();
        Audit::log('test.one', $project, ['a' => 1]);
        Audit::log('test.two', $this->person('admin'));

        $this->assertNull(Audit::firstBrokenLink());
        $this->artisan('audit:verify')->assertSuccessful();

        $this->expectException(QueryException::class);
        DB::table('audit_logs')->where('action', 'test.one')->update(['action' => 'tampered']);
    }

    public function test_subject_is_part_of_the_hash(): void
    {
        $this->installDemo();
        $project = $this->project();
        $log = Audit::log('test.subject', $project);

        $this->assertSame('project', $log->subject_type);
        $this->assertSame($project->id, $log->subject_id);
        $row = $log->only(['actor_user_id', 'target_user_id', 'subject_type', 'subject_id', 'action', 'metadata', 'ip_address', 'user_agent']);
        $row['created_at'] = $log->created_at->format('Y-m-d H:i:s');
        $row['subject_id'] = $project->id + 1;
        $this->assertNotSame($log->hash, AuditLog::computeHash($log->prev_hash, $row));
    }
}
