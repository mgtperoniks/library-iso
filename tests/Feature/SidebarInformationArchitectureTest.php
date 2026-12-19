<?php

use App\Models\Department;
use App\Models\User;
use App\Support\UiLocale;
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

function makeIaUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

test('unauthenticated users are redirected from departments index and show while authenticated users can access them', function () {
    $dept = Department::create(['code' => 'QA', 'name' => 'Quality Assurance']);

    $this->get(route('departments.index'))->assertRedirect(route('login'));
    $this->get(route('departments.show', $dept))->assertRedirect(route('login'));

    $viewer = makeIaUser('viewer');
    $this->actingAs($viewer)->get(route('departments.index'))->assertOk()->assertSee('QA');
    $this->actingAs($viewer)->get(route('departments.show', $dept))->assertOk()->assertSee('Quality Assurance');
});

test('recycle bin sidebar link is hidden from viewer, auditor, and kabag and visible to admin, mr, and director', function () {
    foreach (['viewer', 'auditor', 'kabag'] as $role) {
        $u = makeIaUser($role);
        $this->actingAs($u)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertDontSee(route('recycle.index'));

        $this->actingAs($u)
            ->get(route('recycle.index'))
            ->assertStatus(403);
    }

    foreach (['admin', 'mr', 'director'] as $role) {
        $u = makeIaUser($role);
        $this->actingAs($u)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee(route('recycle.index'));

        $this->actingAs($u)
            ->get(route('recycle.index'))
            ->assertOk();
    }
});

test('sidebar displays five target IA groups in Indonesian default mode and Traditional Chinese mandarin mode without unimplemented links', function () {
    $mr = makeIaUser('mr');

    $defaultRes = $this->actingAs($mr)
        ->get(route('dashboard.index'))
        ->assertOk()
        ->assertSee('01 — Pengendalian Dokumen')
        ->assertSee('02 — Manajemen Mutu')
        ->assertSee('03 — Pemantauan &amp; Pengukuran', false)
        ->assertSee('04 — Kepatuhan &amp; Rekaman', false)
        ->assertSee('05 — Administrasi Sistem')
        ->assertSee('Dokumen Aktif')
        ->assertSee('Sasaran Mutu')
        ->assertSee('Aset Pengukuran')
        ->assertSee('Tempat Sampah')
        ->assertSee('Departemen')
        ->assertSee('Kategori Dokumen')
        ->assertDontSee('Internal Audit')
        ->assertDontSee('Management Review')
        ->assertDontSee('QMS Calendar')
        ->assertDontSee('Calibration Schedule')
        ->assertDontSee('System Settings');

    $this->actingAs($mr)
        ->withSession(['ui_mode' => UiLocale::MODE_MANDARIN])
        ->get(route('dashboard.index'))
        ->assertOk()
        ->assertSee('01 — 文件管制')
        ->assertSee('02 — 品質管理')
        ->assertSee('03 — 監視與量測')
        ->assertSee('04 — 法規遵循與紀錄')
        ->assertSee('05 — 系統管理')
        ->assertSee('現行文件')
        ->assertSee('回收桶');
});

test('active menu detection highlights explorer without highlighting active documents', function () {
    $mr = makeIaUser('mr');

    $html = $this->actingAs($mr)
        ->get(route('documents.explorer'))
        ->assertOk()
        ->getContent();

    // Active Documents link should NOT have active class when on /documents/explorer
    expect($html)->not->toMatch('/href="[^"]*\/documents"\s+class="iso-nav-link active"/')
        ->and($html)->toMatch('/href="[^"]*\/documents\/explorer"\s+class="iso-nav-link active"/');
});

test('quality objectives submenu renders as collapsible parent without duplicate links and highlights active child', function () {
    $mr = makeIaUser('mr');

    $dashHtml = $this->actingAs($mr)
        ->get(route('dashboard.index'))
        ->assertOk()
        ->assertSee('id="qo-submenu-toggle"', false)
        ->assertSee('Dashboard QMS')
        ->assertSee('Daftar Sasaran')
        ->assertSee('Periode Sasaran')
        ->getContent();

    expect(substr_count($dashHtml, route('quality-objectives.objectives.index')))->toBe(1);

    $periodsHtml = $this->actingAs($mr)
        ->get(route('quality-objectives.periods.index'))
        ->assertOk()
        ->getContent();

    expect($periodsHtml)->toContain('id="qo-submenu" class="iso-nav-sub is-open"')
        ->and($periodsHtml)->toMatch('/href="[^"]*\/quality-objectives\/periods"\s+class="iso-nav-link active"/')
        ->and($periodsHtml)->not->toMatch('/href="[^"]*\/quality-objectives\/dashboard"\s+class="iso-nav-link active"/');
});
