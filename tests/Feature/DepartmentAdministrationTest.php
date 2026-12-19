<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Document;
use App\Models\MeasurementAsset;
use App\Models\QualityObjective;
use App\Models\QualityObjectivePeriod;
use App\Models\User;
use App\Support\UiLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['admin', 'mr', 'director', 'kabag', 'auditor', 'viewer'] as $role) {
        Role::firstOrCreate(['name' => $role]);
    }
});

function makeDeptUser(string $role, ?Department $dept = null): User
{
    $user = User::factory()->create(['department_id' => $dept?->id]);
    $user->assignRole($role);

    return $user;
}

test('all authorized roles can view department list and detail', function () {
    $dept = Department::create(['code' => 'QA', 'name' => 'Quality Assurance']);

    foreach (['admin', 'mr', 'director', 'kabag', 'auditor', 'viewer'] as $role) {
        $u = makeDeptUser($role, $dept);
        $this->actingAs($u)->get(route('departments.index'))->assertOk()->assertSee('QA');
        $this->actingAs($u)->get(route('departments.show', $dept))->assertOk()->assertSee('Quality Assurance');
    }
});

test('admin and mr can create department while other roles get 403 on write operations', function () {
    $dept = Department::create(['code' => 'QA', 'name' => 'Quality Assurance']);
    $admin = makeDeptUser('admin');
    $mr = makeDeptUser('mr');

    $this->actingAs($admin)->post(route('departments.store'), [
        'code' => '  prd-new  ',
        'name' => 'Produksi Baru',
        'description' => 'Unit produksi baru',
    ])->assertRedirect(route('departments.index'));

    $created = Department::where('code', 'PRD-NEW')->firstOrFail();
    expect($created->is_active)->toBeTrue()
        ->and($created->deactivated_at)->toBeNull();

    $this->actingAs($mr)->put(route('departments.update', $created), [
        'name' => 'Produksi Baru Rev',
        'description' => 'Diubah oleh MR',
    ])->assertRedirect(route('departments.index'));

    expect($created->fresh()->name)->toBe('Produksi Baru Rev');

    foreach (['director', 'kabag', 'auditor', 'viewer'] as $role) {
        $u = makeDeptUser($role, $dept);
        $this->actingAs($u)->get(route('departments.create'))->assertStatus(403);
        $this->actingAs($u)->post(route('departments.store'), ['code' => 'X1', 'name' => 'X'])->assertStatus(403);
        $this->actingAs($u)->get(route('departments.edit', $dept))->assertStatus(403);
        $this->actingAs($u)->put(route('departments.update', $dept), ['name' => 'Hack'])->assertStatus(403);
        $this->actingAs($u)->post(route('departments.deactivate', $dept))->assertStatus(403);
        $this->actingAs($u)->post(route('departments.reactivate', $dept))->assertStatus(403);
    }
});

test('department code is normalized, must be unique, and cannot be changed after creation', function () {
    $mr = makeDeptUser('mr');
    $dept = Department::create(['code' => 'ACC & FIN', 'name' => 'Accounting & Finance']);

    // Duplicate after normalization
    $this->actingAs($mr)->post(route('departments.store'), [
        'code' => 'acc  &  fin',
        'name' => 'Duplicate',
    ])->assertSessionHasErrors('code');

    // Attempt to change code via update is rejected and model guard keeps original code
    $this->actingAs($mr)->put(route('departments.update', $dept), [
        'code' => 'ACC-NEW',
        'name' => 'Accounting Updated',
    ])->assertSessionHasErrors('code');

    expect($dept->fresh()->code)->toBe('ACC & FIN')
        ->and($dept->fresh()->name)->toBe('Accounting & Finance');

    // Direct Eloquent update attempt on code is also blocked by booted() guard
    $dept->update(['code' => 'HACKED', 'name' => 'Accounting Safe']);
    expect($dept->fresh()->code)->toBe('ACC & FIN')
        ->and($dept->fresh()->name)->toBe('Accounting Safe');
});

test('manager and pic display uses manager -> pic_name -> legacy picList -> dash fallback', function () {
    $mr = makeDeptUser('mr');
    $mgr = User::factory()->create(['name' => 'Budi Manager']);

    $d1 = Department::create(['code' => 'Z1', 'name' => 'Dept Manager', 'manager_id' => $mgr->id]);
    $d2 = Department::create(['code' => 'Z2', 'name' => 'Dept Legacy']);
    $d2->pic_name = 'Siti PIC';
    $d2->save();
    $d3 = Department::create(['code' => 'QA-FL', 'name' => 'QC Flange']);
    $d4 = Department::create(['code' => 'Z4', 'name' => 'Dept Kosong']);

    $this->actingAs($mr)->get(route('departments.index'))
        ->assertOk()
        ->assertSee('Budi Manager')
        ->assertSee('Siti PIC')
        ->assertSee('Kabag QC Flange');

    $this->actingAs($mr)->get(route('departments.show', $d4))
        ->assertOk()
        ->assertSee('-');
});

test('deactivate and reactivate update status atomically, are idempotent without fake audits, and preserve references', function () {
    $admin = makeDeptUser('admin');
    $dept = Department::create(['code' => 'GUD-BHN', 'name' => 'Gudang Bahan']);
    $kabag = makeDeptUser('kabag', $dept);

    $doc = Document::create([
        'doc_code' => 'PJM.GUD-BHN.01',
        'title' => 'Prosedur Gudang',
        'department_id' => $dept->id,
    ]);

    $period = QualityObjectivePeriod::create([
        'title' => 'FY 2026',
        'year' => 2026,
        'start_date' => '2026-01-01',
        'end_date' => '2026-12-31',
    ]);

    $qo = QualityObjective::create([
        'period_id' => $period->id,
        'department_id' => $dept->id,
        'code' => 'QO-01',
        'process_name' => 'Gudang',
        'objective_statement' => 'Zero stockout',
        'kpi_indicator' => 'Stock accuracy',
        'unit' => '%',
        'target_value' => 99,
        'target_polarity' => 'gte',
        'monitoring_frequency' => 'monthly',
        'created_by' => $admin->id,
    ]);

    $asset = MeasurementAsset::create([
        'asset_code' => 'MA-001',
        'equipment_name' => 'Timbangan Digital',
        'equipment_category' => 'Mass',
        'equipment_type' => 'Working Equipment',
        'department_id' => $dept->id,
        'status' => 'Active',
    ]);

    // Deactivate
    $this->actingAs($admin)->post(route('departments.deactivate', $dept))
        ->assertRedirect(route('departments.index'));

    $dept->refresh();
    expect($dept->is_active)->toBeFalse()
        ->and($dept->deactivated_at)->not->toBeNull()
        ->and(Department::active()->whereKey($dept->id)->exists())->toBeFalse()
        ->and($doc->fresh()->department_id)->toBe($dept->id)
        ->and($kabag->fresh()->department_id)->toBe($dept->id)
        ->and($qo->fresh()->department_id)->toBe($dept->id)
        ->and($asset->fresh()->department_id)->toBe($dept->id);

    // Repeated deactivate must not create a duplicate audit log
    $this->actingAs($admin)->post(route('departments.deactivate', $dept))
        ->assertRedirect(route('departments.index'));
    expect(AuditLog::where('event', 'department_deactivated')->count())->toBe(1);

    // Inactive department remains visible on detail page
    $this->actingAs($kabag)->get(route('departments.show', $dept))
        ->assertOk()
        ->assertSee('Nonaktif')
        ->assertSee('PJM.GUD-BHN.01');

    // Reactivate
    $this->actingAs($admin)->post(route('departments.reactivate', $dept))
        ->assertRedirect(route('departments.index'));

    $dept->refresh();
    expect($dept->is_active)->toBeTrue()
        ->and($dept->deactivated_at)->toBeNull()
        ->and(AuditLog::where('event', 'department_reactivated')->count())->toBe(1);

    // Repeated reactivate must not create a duplicate audit log
    $this->actingAs($admin)->post(route('departments.reactivate', $dept))
        ->assertRedirect(route('departments.index'));
    expect(AuditLog::where('event', 'department_reactivated')->count())->toBe(1);
});

test('audit log records actor and payload and rolls back department change if audit fails', function () {
    $mr = makeDeptUser('mr');

    $this->actingAs($mr)->post(route('departments.store'), [
        'code' => 'MTC',
        'name' => 'Maintenance',
        'description' => 'Pemeliharaan mesin',
    ])->assertRedirect(route('departments.index'));

    $log = AuditLog::where('event', 'department_created')->firstOrFail();
    $dept = Department::where('code', 'MTC')->firstOrFail();

    expect($log->user_id)->toBe($mr->id)
        ->and($log->detail['department_id'])->toBe($dept->id)
        ->and($log->detail['department_code'])->toBe('MTC')
        ->and($log->detail['new_values']['name'])->toBe('Maintenance');

    // Simulate AuditLog failure during update -> Department update must roll back
    AuditLog::creating(function () {
        throw new \RuntimeException('Simulated audit failure');
    });

    $this->withoutExceptionHandling();
    try {
        $this->actingAs($mr)->put(route('departments.update', $dept), [
            'name' => 'Maintenance Gagal',
        ]);
        $this->fail('Expected RuntimeException');
    } catch (\RuntimeException $e) {
        expect($e->getMessage())->toBe('Simulated audit failure');
    } finally {
        AuditLog::flushEventListeners();
    }

    expect($dept->fresh()->name)->toBe('Maintenance');
});

test('no destroy route exists for departments and Indonesian/Mandarin localization works', function () {
    expect(Route::has('departments.destroy'))->toBeFalse();

    $mr = makeDeptUser('mr');
    $dept = Department::create(['code' => 'QA', 'name' => 'Quality Assurance']);
    $dept->is_active = false;
    $dept->deactivated_at = now();
    $dept->save();

    $this->actingAs($mr)->get(route('departments.index'))
        ->assertOk()
        ->assertSee('Tambah Departemen')
        ->assertSee('Nonaktif');

    $this->actingAs($mr)
        ->withSession(['ui_mode' => UiLocale::MODE_MANDARIN])
        ->get(route('departments.index'))
        ->assertOk()
        ->assertSee('新增部門')
        ->assertSee('已停用');
});
