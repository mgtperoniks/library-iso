@extends('layouts.iso')

@section('title', \App\Support\UiLocale::t('admin.departments_title', 'Daftar Departemen'))

@section('content')
<div style="width:100%;max-width:none;margin:0;padding:0;box-sizing:border-box;">
  <div style="background:#fff;border-radius:16px;padding:24px;box-shadow:0 8px 24px rgba(20,40,80,0.04);box-sizing:border-box;">

    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:18px;flex-wrap:wrap;gap:12px;">
      <h2 style="margin:0;font-size:1.35rem;font-weight:700;color:#0f172a;">
        {{ \App\Support\UiLocale::t('admin.departments_title', 'Daftar Departemen') }}
      </h2>
      @if($canManage)
        <a href="{{ route('departments.create') }}"
           style="display:inline-flex;align-items:center;gap:6px;padding:8px 18px;background:#1d4ed8;color:#fff;border-radius:999px;font-weight:600;text-decoration:none;font-size:0.86rem;">
          <span class="material-symbols-outlined" style="font-size:18px;">add</span>
          {{ \App\Support\UiLocale::t('departments_page.add_dept', 'Tambah Departemen') }}
        </a>
      @endif
    </div>

    @if(session('success'))
      <div style="margin-bottom:14px;padding:10px 14px;background:#dcfce7;border:1px solid #bbf7d0;color:#166534;border-radius:8px;font-size:0.86rem;font-weight:600;">
        {{ session('success') }}
      </div>
    @endif

    <div style="width:100%;max-width:100%;overflow-x:auto;">
      <table style="width:100%;border-collapse:collapse;">
        <thead>
          <tr style="text-align:left;border-bottom:2px solid #e2e8f0;background:#f8fafc;">
            <th style="padding:10px 10px;font-size:0.76rem;font-weight:700;color:#334155;text-transform:uppercase;">{{ \App\Support\UiLocale::t('labels.code', 'Kode') }}</th>
            <th style="padding:10px 10px;font-size:0.76rem;font-weight:700;color:#334155;text-transform:uppercase;">{{ \App\Support\UiLocale::t('departments_page.dept_name', 'Nama Departemen') }}</th>
            <th style="padding:10px 10px;font-size:0.76rem;font-weight:700;color:#334155;text-transform:uppercase;">{{ \App\Support\UiLocale::t('departments_page.pic', 'Manager / PIC') }}</th>
            <th style="padding:10px 10px;font-size:0.76rem;font-weight:700;color:#334155;text-transform:uppercase;text-align:center;">{{ \App\Support\UiLocale::t('departments_page.total_docs', 'Dokumen Terkait') }}</th>
            <th style="padding:10px 10px;font-size:0.76rem;font-weight:700;color:#334155;text-transform:uppercase;">{{ \App\Support\UiLocale::t('departments_page.status', 'Status') }}</th>
            <th style="padding:10px 10px;font-size:0.76rem;font-weight:700;color:#334155;text-transform:uppercase;">{{ \App\Support\UiLocale::t('departments_page.updated_at', 'Diperbarui') }}</th>
            <th style="padding:10px 10px;font-size:0.76rem;font-weight:700;color:#334155;text-transform:uppercase;text-align:right;">{{ \App\Support\UiLocale::t('labels.action', 'Aksi') }}</th>
          </tr>
        </thead>
        <tbody>
          @foreach($departments as $dept)
            @php
              $managerDisplay = $dept->manager?->name ?? $dept->pic_name ?? ($picList[$dept->code] ?? '-');
            @endphp
            <tr style="border-bottom:1px solid #f1f5f9;{{ !$dept->is_active ? 'background:#f8fafc;opacity:0.86;' : '' }}">
              <td style="padding:10px 10px;font-family:Consolas,Monaco,monospace;font-weight:700;color:#0f172a;white-space:nowrap;">
                {{ $dept->code }}
              </td>
              <td style="padding:10px 10px;color:#1e293b;font-weight:500;">
                {{ \App\Support\UiLocale::department($dept->code, $dept->name) }}
              </td>
              <td style="padding:10px 10px;color:#475569;font-size:0.86rem;">
                {{ $managerDisplay }}
              </td>
              <td style="padding:10px 10px;text-align:center;white-space:nowrap;">
                <span style="display:inline-block;background:#e8f0ff;color:#2563eb;padding:3px 10px;border-radius:999px;font-weight:600;font-size:0.8rem;" title="Aktif">
                  {{ $dept->active_count ?? 0 }}
                </span>
                <span style="color:#64748b;font-size:0.78rem;margin-left:4px;">
                  / {{ $dept->total_documents_count ?? 0 }}
                </span>
              </td>
              <td style="padding:10px 10px;white-space:nowrap;">
                @if($dept->is_active)
                  <span style="display:inline-flex;align-items:center;padding:3px 9px;border-radius:999px;font-size:0.74rem;font-weight:600;background:#dcfce7;color:#166534;">
                    {{ \App\Support\UiLocale::t('departments_page.active', 'Aktif') }}
                  </span>
                @else
                  <span style="display:inline-flex;align-items:center;padding:3px 9px;border-radius:999px;font-size:0.74rem;font-weight:600;background:#fee2e2;color:#991b1b;">
                    {{ \App\Support\UiLocale::t('departments_page.inactive', 'Nonaktif') }}
                  </span>
                @endif
              </td>
              <td style="padding:10px 10px;color:#64748b;font-size:0.8rem;white-space:nowrap;">
                {{ $dept->updated_at?->format('d M Y') ?? '-' }}
              </td>
              <td style="padding:10px 10px;text-align:right;white-space:nowrap;">
                <div style="display:inline-flex;align-items:center;gap:6px;flex-wrap:wrap;justify-content:flex-end;">
                  <a href="{{ route('departments.show', $dept->id) }}"
                     style="display:inline-block;padding:5px 12px;background:#1d4ed8;color:#fff;border-radius:999px;font-weight:600;text-decoration:none;font-size:0.8rem;">
                    {{ \App\Support\UiLocale::t('departments_page.open_docs', 'Buka Dokumen') }}
                  </a>
                  @if($canManage)
                    <a href="{{ route('departments.edit', $dept->id) }}"
                       style="display:inline-block;padding:5px 12px;background:#f1f5f9;color:#334155;border:1px solid #cbd5e1;border-radius:999px;font-weight:600;text-decoration:none;font-size:0.8rem;">
                      {{ \App\Support\UiLocale::t('departments_page.edit', 'Edit') }}
                    </a>
                    @if(!$dept->is_active)
                      <form method="POST" action="{{ route('departments.reactivate', $dept->id) }}" style="display:inline;" onsubmit="return confirm('{{ \App\Support\UiLocale::t('departments_page.confirm_reactivate', 'Aktifkan kembali departemen ini?') }}')">
                        @csrf
                        <button type="submit" style="padding:5px 12px;background:#f0fdf4;color:#15803d;border:1px solid #bbf7d0;border-radius:999px;font-weight:600;cursor:pointer;font-size:0.8rem;">
                          {{ \App\Support\UiLocale::t('departments_page.reactivate', 'Aktifkan') }}
                        </button>
                      </form>
                    @endif
                  @endif
                </div>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>

  </div>
</div>
@endsection
