<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DepartmentController extends Controller
{
    use AuthorizesRequests;

    public const LEGACY_PIC_LIST = [
        'DIR' => 'Direktur',
        'MR' => 'Management Representative',
        'PRS' => 'Manajer HR',
        'PPIC' => 'Manajer PPIC',
        'MKT-EXIM' => 'Manajer Marketing-Exim',
        'PBL' => 'Manajer Pembelian',
        'PRD-FL' => 'Manajer Produksi Flange',
        'PRD-PF' => 'Manajer Produksi Fitting',
        'QA-FL' => 'Kabag QC Flange',
        'QA-PF' => 'Kabag QC Fitting',
        'QA-BHN' => 'Supervisor QC Bahan Baku',
        'QA-AL' => 'Supervisor QC Aluminium',
        'MTC' => 'Kabag Maintenance',
        'TAX' => 'Manajer Pajak',
        'ACC & FIN' => 'Manajer Accounting & Finance',
        'GUD-JFL' => 'Supervisor Gudang Jadi Flange',
        'GUD-JPF' => 'Supervisor Gudang Jadi Fitting',
        'GUD-BHN' => 'Supervisor Gudang Bahan',
        'PAM' => 'Kepala Keamanan',
        'LILIN-PF' => 'Supervisor Lilin Fitting',
        'COR-PF' => 'Kabag Cor Fitting',
        'COR-FL' => 'Kabag Cor Flange',
        'NT-PF' => 'Supervisor Netto Fitting',
        'NT-FL' => 'Supervisor Netto Flange',
        'BBT-FL' => 'Supervisor Bubut Flange',
        'BOR-FL' => 'Supervisor Bor Flange',
        'BBT-PF' => 'Kabag Bubut Fitting',
        'MNJ' => 'Manajemen',
    ];

    public function index(Request $request)
    {
        $this->authorize('viewAny', Department::class);

        $activeStatuses = ['approved', 'published'];
        $pendingStatuses = ['draft', 'submitted', 'in_review', 'pending'];

        $departments = Department::with('manager:id,name,email')
            ->withCount([
                'documents as total_documents_count',
                'documents as active_count' => function ($q) use ($activeStatuses) {
                    $q->whereHas('versions', function ($v) use ($activeStatuses) {
                        $v->whereIn('status', $activeStatuses);
                    });
                },
                'documents as pending_count' => function ($q) use ($pendingStatuses) {
                    $q->whereHas('versions', function ($v) use ($pendingStatuses) {
                        $v->whereIn('status', $pendingStatuses);
                    });
                },
            ])
            ->orderByDesc('is_active')
            ->orderBy('code')
            ->get();

        $picList = self::LEGACY_PIC_LIST;
        $canManage = $request->user()?->can('create', Department::class) ?? false;

        return view('departments.index', compact('departments', 'picList', 'canManage'));
    }

    public function create(Request $request)
    {
        $this->authorize('create', Department::class);

        $users = User::orderBy('name')->get(['id', 'name', 'email']);

        return view('departments.create', compact('users'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Department::class);

        $normalizedCode = $this->normalizeCode((string) $request->input('code', ''));
        $request->merge(['code' => $normalizedCode]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9][A-Z0-9\- &]*$/', 'unique:departments,code'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'manager_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $user = $request->user();

        $department = DB::transaction(function () use ($validated, $user, $request) {
            $dept = Department::create([
                'code' => $validated['code'],
                'name' => trim($validated['name']),
                'description' => isset($validated['description']) && trim($validated['description']) !== ''
                    ? trim($validated['description'])
                    : null,
                'manager_id' => $validated['manager_id'] ?? null,
                'is_active' => true,
                'deactivated_at' => null,
            ]);

            $this->recordDepartmentAudit(
                event: 'department_created',
                actor: $user,
                department: $dept,
                oldValues: [],
                newValues: [
                    'code' => $dept->code,
                    'name' => $dept->name,
                    'description' => $dept->description,
                    'manager_id' => $dept->manager_id,
                    'is_active' => true,
                ],
                summary: "Departemen {$dept->code} ({$dept->name}) dibuat.",
                ip: $request->ip()
            );

            return $dept;
        });

        return redirect()
            ->route('departments.index')
            ->with('success', "Departemen {$department->code} berhasil ditambahkan.");
    }

    public function show(Request $request, Department $department)
    {
        $this->authorize('view', $department);

        $department->loadMissing('manager:id,name,email');
        $activeStatusList = ['approved', 'published'];

        $documents = Document::with(['versions' => function ($q) {
            $q->orderByDesc('created_at');
        }])
            ->where('department_id', $department->id)
            ->orderBy('doc_code')
            ->get();

        $activeCount = $documents->filter(function ($doc) use ($activeStatusList) {
            return $doc->versions->contains(function ($v) use ($activeStatusList) {
                return in_array($v->status, $activeStatusList, true);
            });
        })->count();

        $related = collect();
        try {
            if (DB::getSchemaBuilder()->hasTable('document_relations')) {
                $myDocIds = $documents->pluck('id')->filter()->values()->all();

                if (! empty($myDocIds)) {
                    $related = DB::table('document_relations as dr')
                        ->join('documents as d', function ($join) use ($myDocIds) {
                            $join->on('d.id', '=', DB::raw('CASE WHEN dr.related_document_id IN (' . implode(',', array_map('intval', $myDocIds)) . ') THEN dr.document_id ELSE dr.related_document_id END'));
                        })
                        ->select('d.id', 'd.doc_code', 'd.title', 'd.department_id')
                        ->where(function ($q) use ($myDocIds) {
                            $q->whereIn('dr.document_id', $myDocIds)
                                ->orWhereIn('dr.related_document_id', $myDocIds);
                        })
                        ->groupBy('d.id', 'd.doc_code', 'd.title', 'd.department_id')
                        ->get();
                }
            }
        } catch (\Throwable $e) {
            $related = collect();
        }

        $picList = self::LEGACY_PIC_LIST;
        $canManage = $request->user()?->can('update', $department) ?? false;

        return view('departments.show', compact('department', 'documents', 'activeCount', 'related', 'picList', 'canManage'));
    }

    public function edit(Request $request, Department $department)
    {
        $this->authorize('update', $department);

        $users = User::orderBy('name')->get(['id', 'name', 'email']);

        return view('departments.edit', compact('department', 'users'));
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $this->authorize('update', $department);

        if ($request->filled('code')) {
            $submittedCode = $this->normalizeCode((string) $request->input('code'));
            if ($submittedCode !== strtoupper($department->code)) {
                throw ValidationException::withMessages([
                    'code' => 'Kode departemen bersifat permanen dan tidak dapat diubah setelah dibuat.',
                ]);
            }
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'manager_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $user = $request->user();

        DB::transaction(function () use ($department, $validated, $user, $request) {
            $locked = $this->lockDepartment($department->id);

            $oldValues = [
                'name' => $locked->name,
                'description' => $locked->description,
                'manager_id' => $locked->manager_id,
            ];

            $newName = trim($validated['name']);
            $newDesc = isset($validated['description']) && trim($validated['description']) !== ''
                ? trim($validated['description'])
                : null;
            $newManagerId = ! empty($validated['manager_id']) ? (int) $validated['manager_id'] : null;

            $locked->update([
                'name' => $newName,
                'description' => $newDesc,
                'manager_id' => $newManagerId,
            ]);

            $newValues = [
                'name' => $locked->name,
                'description' => $locked->description,
                'manager_id' => $locked->manager_id,
            ];

            if ($oldValues !== $newValues) {
                $this->recordDepartmentAudit(
                    event: 'department_updated',
                    actor: $user,
                    department: $locked,
                    oldValues: $oldValues,
                    newValues: $newValues,
                    summary: "Departemen {$locked->code} diperbarui.",
                    ip: $request->ip()
                );
            }
        });

        return redirect()
            ->route('departments.index')
            ->with('success', "Departemen {$department->code} berhasil diperbarui.");
    }

    public function deactivate(Request $request, Department $department): RedirectResponse
    {
        $this->authorize('toggleActive', $department);

        $user = $request->user();
        $changed = DB::transaction(function () use ($department, $user, $request) {
            $locked = $this->lockDepartment($department->id);

            if (! $locked->is_active) {
                return false;
            }

            $oldValues = [
                'is_active' => true,
                'deactivated_at' => null,
            ];

            $now = now();
            $locked->is_active = false;
            $locked->deactivated_at = $now;
            $locked->save();

            $this->recordDepartmentAudit(
                event: 'department_deactivated',
                actor: $user,
                department: $locked,
                oldValues: $oldValues,
                newValues: [
                    'is_active' => false,
                    'deactivated_at' => $now->toIso8601String(),
                ],
                summary: "Departemen {$locked->code} dinonaktifkan.",
                ip: $request->ip()
            );

            return true;
        });

        return redirect()
            ->route('departments.index')
            ->with('success', $changed
                ? "Departemen {$department->code} berhasil dinonaktifkan."
                : "Departemen {$department->code} sudah berstatus nonaktif.");
    }

    public function reactivate(Request $request, Department $department): RedirectResponse
    {
        $this->authorize('toggleActive', $department);

        $user = $request->user();
        $changed = DB::transaction(function () use ($department, $user, $request) {
            $locked = $this->lockDepartment($department->id);

            if ($locked->is_active) {
                return false;
            }

            $oldValues = [
                'is_active' => false,
                'deactivated_at' => $locked->deactivated_at?->toIso8601String(),
            ];

            $locked->is_active = true;
            $locked->deactivated_at = null;
            $locked->save();

            $this->recordDepartmentAudit(
                event: 'department_reactivated',
                actor: $user,
                department: $locked,
                oldValues: $oldValues,
                newValues: [
                    'is_active' => true,
                    'deactivated_at' => null,
                ],
                summary: "Departemen {$locked->code} diaktifkan kembali.",
                ip: $request->ip()
            );

            return true;
        });

        return redirect()
            ->route('departments.index')
            ->with('success', $changed
                ? "Departemen {$department->code} berhasil diaktifkan kembali."
                : "Departemen {$department->code} sudah berstatus aktif.");
    }

    protected function normalizeCode(string $raw): string
    {
        $collapsed = preg_replace('/\s+/', ' ', trim($raw));

        return strtoupper((string) $collapsed);
    }

    protected function lockDepartment(int $departmentId): Department
    {
        $query = Department::whereKey($departmentId);
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    protected function recordDepartmentAudit(
        string $event,
        ?User $actor,
        Department $department,
        array $oldValues,
        array $newValues,
        string $summary,
        ?string $ip
    ): void {
        AuditLog::create([
            'event' => $event,
            'user_id' => $actor?->id,
            'document_id' => null,
            'document_version_id' => null,
            'detail' => [
                'actor_id' => $actor?->id,
                'department_id' => $department->id,
                'department_code' => $department->code,
                'old_values' => $oldValues,
                'new_values' => $newValues,
                'action_summary' => $summary,
            ],
            'ip' => $ip,
        ]);
    }
}
