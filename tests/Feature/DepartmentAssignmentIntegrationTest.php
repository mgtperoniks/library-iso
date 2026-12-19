<?php

use App\Models\Category;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\MeasurementAsset;
use App\Models\QualityObjective;
use App\Models\QualityObjectivePeriod;
use App\Models\User;
use App\Services\DocumentAuthorizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    if (! Schema::hasColumn('documents', 'related_links')) {
        Schema::table('documents', function ($table) {
            $table->text('related_links')->nullable();
        });
    }

    foreach (['admin', 'mr', 'director', 'kabag', 'auditor', 'viewer'] as $role) {
        Role::firstOrCreate(['name' => $role]);
    }
});

function makeIa2cUser(string $role, ?Department $dept = null): User
{
    $user = User::factory()->create(['department_id' => $dept?->id]);
    $user->assignRole($role);

    return $user;
}

function makeInactiveDept(string $code, string $name): Department
{
    $dept = Department::create(['code' => $code, 'name' => $name]);
    $dept->is_active = false;
    $dept->deactivated_at = now();
    $dept->save();

    return $dept;
}

test('inactive department is excluded from new-assignment dropdowns across documents, measurement assets, and quality objectives', function () {
    $active = Department::create(['code' => 'QA', 'name' => 'Quality Assurance']);
    $inactive = makeInactiveDept('OLD-DEPT', 'Departemen Lama');
    $mr = makeIa2cUser('mr', $active);

    // Document create
    $this->actingAs($mr)->get(route('documents.create'))
        ->assertOk()
        ->assertSee('QA')
        ->assertDontSee('OLD-DEPT');

    // Measurement Asset create
    $this->actingAs($mr)->get(route('measurement-assets.create'))
        ->assertOk()
        ->assertSee('QA')
        ->assertDontSee('OLD-DEPT');

    // Quality Objective create (requires admin or kabag per QualityObjectivePolicy)
    $admin = makeIa2cUser('admin', $active);
    $this->actingAs($admin)->get(route('quality-objectives.objectives.create'))
        ->assertOk()
        ->assertSee('QA')
        ->assertDontSee('OLD-DEPT');
});

test('backend rejects new record assignment to inactive department across all three modules', function () {
    $active = Department::create(['code' => 'QA', 'name' => 'Quality Assurance']);
    $inactive = makeInactiveDept('OLD-DEPT', 'Departemen Lama');
    $cat = Category::create(['code' => 'IK', 'slug' => 'ik', 'name' => 'Instruksi Kerja']);
    $mr = makeIa2cUser('mr', $active);

    // Document store
    $this->actingAs($mr)->post(route('documents.store'), [
        'doc_code' => 'IK.OLD.01',
        'title' => 'Doc Inactive Dept',
        'category_id' => $cat->id,
        'department_id' => $inactive->id,
        'pasted_text' => 'Isi dokumen.',
        'change_note' => 'Baseline v1',
    ])->assertSessionHasErrors('department_id');
    expect(Document::where('doc_code', 'IK.OLD.01')->exists())->toBeFalse();

    // Measurement Asset store
    $this->actingAs($mr)->post(route('measurement-assets.store'), [
        'asset_code' => 'MA-INACTIVE-01',
        'equipment_name' => 'Caliper',
        'equipment_category' => 'Dimensional',
        'equipment_type' => 'Working Equipment',
        'department_id' => $inactive->id,
        'calibration_interval_months' => 12,
        'status' => 'Active',
    ])->assertSessionHasErrors('department_id');
    expect(MeasurementAsset::where('asset_code', 'MA-INACTIVE-01')->exists())->toBeFalse();

    // Quality Objective store
    $period = QualityObjectivePeriod::create([
        'title' => 'FY 2026',
        'year' => 2026,
        'start_date' => '2026-01-01',
        'end_date' => '2026-12-31',
        'status' => 'active',
    ]);
    $admin = makeIa2cUser('admin', $active);
    $this->actingAs($admin)->post(route('quality-objectives.objectives.store'), [
        'period_id' => $period->id,
        'department_id' => $inactive->id,
        'process_name' => 'Proses Lama',
        'objective_statement' => 'Target',
        'kpi_indicator' => 'KPI',
        'target_value' => 95,
        'target_polarity' => 'gte',
        'monitoring_frequency' => 'monthly',
    ])->assertSessionHasErrors('department_id');
    expect(QualityObjective::count())->toBe(0);
});

test('existing records keep inactive department when editing unrelated fields, block reassignment to another inactive department, and allow reassignment to active department', function () {
    $active = Department::create(['code' => 'QA', 'name' => 'Quality Assurance']);
    $inactive1 = makeInactiveDept('OLD-1', 'Departemen Lama 1');
    $inactive2 = makeInactiveDept('OLD-2', 'Departemen Lama 2');
    $cat = Category::create(['code' => 'IK', 'slug' => 'ik', 'name' => 'Instruksi Kerja']);
    $mr = makeIa2cUser('mr', $active);

    // 1. Document
    $doc = Document::create([
        'doc_code' => 'IK.OLD-1.01',
        'title' => 'Dokumen Lama',
        'department_id' => $inactive1->id,
        'category_id' => $cat->id,
        'review_frequency' => 12,
    ]);
    DocumentVersion::create([
        'document_id' => $doc->id,
        'version_label' => 'v1',
        'status' => 'draft',
        'approval_stage' => 'KABAG',
        'file_path' => 'dummy/v1.pdf',
        'pasted_text' => 'Isi v1',
        'plain_text' => 'Isi v1',
        'created_by' => $mr->id,
    ]);

    // Edit title while keeping inactive1 -> allowed
    $this->actingAs($mr)->put(route('documents.updateCombined', $doc), [
        'title' => 'Dokumen Lama Judul Baru',
        'department_id' => $inactive1->id,
        'category_id' => $cat->id,
        'version_label' => 'v1',
        'review_frequency' => 12,
    ])->assertSessionHasNoErrors();
    expect($doc->fresh()->title)->toBe('Dokumen Lama Judul Baru')
        ->and($doc->fresh()->department_id)->toBe($inactive1->id);

    // Reassign to inactive2 -> rejected
    $this->actingAs($mr)->put(route('documents.updateCombined', $doc), [
        'title' => 'Dokumen Lama Judul Baru',
        'department_id' => $inactive2->id,
        'category_id' => $cat->id,
        'version_label' => 'v1',
        'review_frequency' => 12,
    ])->assertSessionHasErrors('department_id');
    expect($doc->fresh()->department_id)->toBe($inactive1->id);

    // Reassign to active -> allowed
    $this->actingAs($mr)->put(route('documents.updateCombined', $doc), [
        'title' => 'Dokumen Lama Judul Baru',
        'department_id' => $active->id,
        'category_id' => $cat->id,
        'version_label' => 'v1',
        'review_frequency' => 12,
    ])->assertSessionHasNoErrors();
    expect($doc->fresh()->department_id)->toBe($active->id);

    // 2. Measurement Asset
    $asset = MeasurementAsset::create([
        'asset_code' => 'MA-OLD-01',
        'equipment_name' => 'Timbangan Lama',
        'equipment_category' => 'Mass',
        'equipment_type' => 'Working Equipment',
        'department_id' => $inactive1->id,
        'calibration_interval_months' => 12,
        'status' => 'Active',
    ]);

    $this->actingAs($mr)->put(route('measurement-assets.update', $asset->id), [
        'equipment_name' => 'Timbangan Lama Terawat',
        'equipment_category' => 'Mass',
        'equipment_type' => 'Working Equipment',
        'department_id' => $inactive1->id,
        'calibration_interval_months' => 12,
        'status' => 'Active',
    ])->assertSessionHasNoErrors();
    expect($asset->fresh()->equipment_name)->toBe('Timbangan Lama Terawat')
        ->and($asset->fresh()->department_id)->toBe($inactive1->id);

    $this->actingAs($mr)->put(route('measurement-assets.update', $asset->id), [
        'equipment_name' => 'Timbangan Lama Terawat',
        'equipment_category' => 'Mass',
        'equipment_type' => 'Working Equipment',
        'department_id' => $inactive2->id,
        'calibration_interval_months' => 12,
        'status' => 'Active',
    ])->assertSessionHasErrors('department_id');

    $this->actingAs($mr)->put(route('measurement-assets.update', $asset->id), [
        'equipment_name' => 'Timbangan Lama Terawat',
        'equipment_category' => 'Mass',
        'equipment_type' => 'Working Equipment',
        'department_id' => $active->id,
        'calibration_interval_months' => 12,
        'status' => 'Active',
    ])->assertSessionHasNoErrors();
    expect($asset->fresh()->department_id)->toBe($active->id);

    // 3. Quality Objective
    $period = QualityObjectivePeriod::create([
        'title' => 'FY 2026',
        'year' => 2026,
        'start_date' => '2026-01-01',
        'end_date' => '2026-12-31',
        'status' => 'active',
    ]);
    $qo = QualityObjective::create([
        'period_id' => $period->id,
        'department_id' => $inactive1->id,
        'code' => 'QO-OLD-01',
        'process_name' => 'Proses Lama',
        'objective_statement' => 'Target Awal',
        'kpi_indicator' => 'KPI',
        'target_value' => 90,
        'target_polarity' => 'gte',
        'monitoring_frequency' => 'monthly',
        'created_by' => $mr->id,
    ]);

    $admin = makeIa2cUser('admin', $active);
    $this->actingAs($admin)->put(route('quality-objectives.objectives.update', $qo->id), [
        'period_id' => $period->id,
        'department_id' => $inactive1->id,
        'process_name' => 'Proses Lama Diperbarui',
        'objective_statement' => 'Target Baru',
        'kpi_indicator' => 'KPI',
        'target_value' => 95,
        'target_polarity' => 'gte',
        'monitoring_frequency' => 'monthly',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($qo->fresh()->process_name)->toBe('Proses Lama Diperbarui')
        ->and($qo->fresh()->department_id)->toBe($inactive1->id);

    $this->actingAs($mr)->put(route('quality-objectives.objectives.update', $qo->id), [
        'period_id' => $period->id,
        'department_id' => $inactive2->id,
        'process_name' => 'Proses Lama Diperbarui',
        'objective_statement' => 'Target Baru',
        'kpi_indicator' => 'KPI',
        'target_value' => 95,
        'target_polarity' => 'gte',
        'monitoring_frequency' => 'monthly',
    ])->assertSessionHasErrors('department_id');
});

test('historical filters, document explorer, and graph view preserve inactive department records', function () {
    $inactive = makeInactiveDept('HIST-DEPT', 'Departemen Historis');
    $cat = Category::create(['code' => 'PJM', 'slug' => 'pjm', 'name' => 'Prosedur']);
    $mr = makeIa2cUser('mr', $inactive);

    $doc = Document::create([
        'doc_code' => 'PJM.HIST-DEPT.01',
        'title' => 'Prosedur Historis',
        'department_id' => $inactive->id,
        'category_id' => $cat->id,
    ]);
    $ver = DocumentVersion::create([
        'document_id' => $doc->id,
        'version_label' => 'v1',
        'status' => 'approved',
        'approval_stage' => 'DONE',
        'file_path' => 'dummy/v1.pdf',
        'pasted_text' => 'Isi historis.',
        'plain_text' => 'Isi historis.',
        'created_by' => $mr->id,
    ]);
    $doc->current_version_id = $ver->id;
    $doc->save();

    // Explorer shows inactive department in filter and resolves record
    $this->actingAs($mr)
        ->get(route('documents.explorer', ['department' => 'HIST-DEPT']))
        ->assertOk()
        ->assertSee('HIST-DEPT')
        ->assertSee('PJM.HIST-DEPT.01');

    // Graph JSON resolves inactive department node
    $this->actingAs($mr)
        ->getJson(route('documents.graph.data', ['department' => $inactive->id]))
        ->assertOk()
        ->assertJsonFragment([
            'doc_code' => 'PJM.HIST-DEPT.01',
            'department_code' => 'HIST-DEPT',
        ]);
});

test('kabag retains strict department boundary and gains zero global access after department deactivation', function () {
    $deptA = makeInactiveDept('DEPT-A', 'Departemen A');
    $deptB = Department::create(['code' => 'DEPT-B', 'name' => 'Departemen B']);
    $kabagA = makeIa2cUser('kabag', $deptA);

    $docB = Document::create([
        'doc_code' => 'IK.DEPT-B.01',
        'title' => 'Dokumen B',
        'department_id' => $deptB->id,
    ]);

    $auth = app(DocumentAuthorizationService::class);

    expect($kabagA->fresh()->department_id)->toBe($deptA->id)
        ->and($auth->canEditMetadata($kabagA, $docB))->toBeFalse()
        ->and($auth->canCreateRevision($kabagA, $docB))->toBeFalse()
        ->and($auth->canDownloadMaster($kabagA, $docB))->toBeFalse();
});
