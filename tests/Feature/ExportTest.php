<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Services\Tasks;
use Tests\TestCase;

class ExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        $project = $this->project(['rnd']);
        $tasks = app(Tasks::class);
        $parent = $tasks->create($project, ['title' => 'Δείγμα', 'due_date' => today_local()->subDay()->toDateString()], $this->person('manager'));
        $tasks->create($project, ['title' => 'Υποεργασία', 'parent_id' => $parent->id], $this->person('manager'));
    }

    public function test_project_excel_and_pdf(): void
    {
        $member = $this->person('manager');

        $xlsx = $this->actingAs($member)->get('/projects/TST/export.xlsx');
        $xlsx->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith('PK', $xlsx->streamedContent());

        $pdf = $this->actingAs($member)->get('/projects/TST/export.pdf');
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertTrue(AuditLog::where('action', 'export.project_pdf')->exists());
    }

    public function test_outsiders_cannot_export(): void
    {
        $this->actingAs($this->person('sales'))->get('/projects/TST/export.xlsx')->assertForbidden();
        $this->actingAs($this->person('sales'))->get('/projects/TST/export.pdf')->assertForbidden();
        $this->actingAs($this->person('manager'))->get('/admin/overview.xlsx')->assertForbidden();
    }

    public function test_admin_overview_excel(): void
    {
        $response = $this->actingAs($this->person('auditor'))->get('/admin/overview.xlsx');
        $response->assertOk();
        $this->assertStringStartsWith('PK', $response->streamedContent());
        $this->assertTrue(AuditLog::where('action', 'export.overview')->exists());
    }
}
