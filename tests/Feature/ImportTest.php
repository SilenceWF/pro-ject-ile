<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ImportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    private function xlsx(array $rows): UploadedFile
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray($rows);
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'people.xlsx', null, null, true);
    }

    public function test_excel_is_checked_previewed_and_applied(): void
    {
        $admin = $this->person('admin');
        $file = $this->xlsx([
            ['name', 'email', 'role', 'departments', 'job_title'],
            ['Πέτρος Νέος', 'Petros@Helios-Foods.example', '', 'quality;rnd*', 'Τεχνολόγος'],
            ['Μαρία Σταύρου', 'sales@helios-foods.example', 'manager', 'sales', ''],
        ]);

        $response = $this->actingAs($admin)->post('/admin/users/import', ['file' => $file]);
        $response->assertRedirect();
        $token = str($response->headers->get('Location'))->after('token=')->toString();

        $this->actingAs($admin)->get('/admin/users/import?token='.$token)->assertOk()->assertSee('Πέτρος Νέος')->assertDontSee(__('admin.import.fix_first'));
        $this->assertNull(User::where('email', 'petros@helios-foods.example')->first());

        $this->actingAs($admin)->post('/admin/users/import/apply', ['token' => $token])->assertRedirect('/admin/users');
        $petros = User::where('email', 'petros@helios-foods.example')->firstOrFail();
        $this->assertSame('member', $petros->role);
        $this->assertTrue((bool) $petros->departments()->where('key', 'rnd')->first()->pivot->is_lead);
        $this->assertSame('manager', $this->person('sales')->role);
        $this->assertTrue(AuditLog::where('action', 'roster.imported')->exists());
    }

    public function test_problems_are_shown_and_nothing_is_applied(): void
    {
        $admin = $this->person('admin');
        $csv = UploadedFile::fake()->createWithContent('people.csv', "name;email;role;departments\nX;not-mail;boss;zzz\n");

        $response = $this->actingAs($admin)->post('/admin/users/import', ['file' => $csv]);
        $token = str($response->headers->get('Location'))->after('token=')->toString();

        $this->actingAs($admin)->get('/admin/users/import?token='.$token)->assertSee(__('admin.import.fix_first'))->assertSee("unknown department 'zzz'");
        $this->actingAs($admin)->post('/admin/users/import/apply', ['token' => $token])->assertSessionHasErrors();
        $this->assertSame(8, User::count());
    }

    public function test_template_and_permissions(): void
    {
        $this->actingAs($this->person('admin'))->get('/admin/users/import/template')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->actingAs($this->person('manager'))->get('/admin/users/import')->assertForbidden();
        $this->actingAs($this->person('admin'))->post('/admin/users/import/apply', ['token' => '../../etc'])->assertNotFound();
    }
}
