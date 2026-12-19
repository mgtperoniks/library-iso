@extends('layouts.iso')

@section('title', \App\Support\UiLocale::t('departments_page.edit_title', 'Edit Departemen'))

@section('content')
<div style="max-width:720px;margin:0 auto;padding:0;box-sizing:border-box;">
  <div style="background:#fff;border-radius:16px;padding:24px;box-shadow:0 8px 24px rgba(20,40,80,0.04);">

    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:18px;flex-wrap:wrap;gap:10px;">
      <div>
        <h2 style="margin:0;font-size:1.3rem;font-weight:700;color:#0f172a;">
          {{ \App\Support\UiLocale::t('departments_page.edit_title', 'Edit Departemen') }} — {{ $department->code }}
        </h2>
      </div>
      <a href="{{ route('departments.index') }}" style="padding:7px 14px;border-radius:999px;background:#f1f5f9;color:#475569;text-decoration:none;font-weight:600;font-size:0.84rem;">
        {{ \App\Support\UiLocale::t('departments_page.back', 'Kembali') }}
      </a>
    </div>

    <div style="margin-bottom:16px;padding:12px 14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;">
      <div style="font-size:0.78rem;font-weight:700;color:#475569;text-transform:uppercase;">
        {{ \App\Support\UiLocale::t('departments_page.code_label', 'Kode Departemen') }}
      </div>
      <div style="font-family:Consolas,Monaco,monospace;font-size:1rem;font-weight:700;color:#0f172a;margin-top:2px;">
        {{ $department->code }}
      </div>
      <div style="font-size:0.76rem;color:#64748b;margin-top:2px;">
        {{ \App\Support\UiLocale::t('departments_page.code_immutable', 'Kode departemen bersifat permanen dan tidak dapat diubah setelah dibuat.') }}
      </div>
      @error('code')
        <div style="color:#dc2626;font-size:0.78rem;margin-top:4px;">{{ $message }}</div>
      @enderror
    </div>

    <form method="POST" action="{{ route('departments.update', $department->id) }}" style="display:grid;gap:14px;">
      @csrf
      @method('PUT')

      <div>
        <label style="display:block;font-size:0.82rem;font-weight:600;color:#334155;margin-bottom:4px;">
          {{ \App\Support\UiLocale::t('departments_page.dept_name', 'Nama Departemen') }} <span style="color:#ef4444;">*</span>
        </label>
        <input type="text" name="name" value="{{ old('name', $department->name) }}" maxlength="255" required
               style="width:100%;height:42px;padding:0 12px;border:1px solid #cbd5e1;border-radius:8px;font-size:0.9rem;box-sizing:border-box;">
        @error('name')
          <div style="color:#dc2626;font-size:0.78rem;margin-top:4px;">{{ $message }}</div>
        @enderror
      </div>

      <div>
        <label style="display:block;font-size:0.82rem;font-weight:600;color:#334155;margin-bottom:4px;">
          {{ \App\Support\UiLocale::t('departments_page.manager', 'Manager Departemen') }}
        </label>
        <select name="manager_id" style="width:100%;height:42px;padding:0 12px;border:1px solid #cbd5e1;border-radius:8px;font-size:0.9rem;box-sizing:border-box;background:#fff;">
          <option value="">{{ \App\Support\UiLocale::t('departments_page.no_manager', '-- Tidak Ditentukan --') }}</option>
          @foreach($users as $u)
            <option value="{{ $u->id }}" {{ (string) old('manager_id', $department->manager_id) === (string) $u->id ? 'selected' : '' }}>
              {{ $u->name }} ({{ $u->email }})
            </option>
          @endforeach
        </select>
        @error('manager_id')
          <div style="color:#dc2626;font-size:0.78rem;margin-top:4px;">{{ $message }}</div>
        @enderror
      </div>

      <div>
        <label style="display:block;font-size:0.82rem;font-weight:600;color:#334155;margin-bottom:4px;">
          {{ \App\Support\UiLocale::t('departments_page.description', 'Deskripsi') }}
        </label>
        <textarea name="description" rows="3" maxlength="2000"
                  style="width:100%;padding:10px 12px;border:1px solid #cbd5e1;border-radius:8px;font-size:0.9rem;box-sizing:border-box;">{{ old('description', $department->description) }}</textarea>
        @error('description')
          <div style="color:#dc2626;font-size:0.78rem;margin-top:4px;">{{ $message }}</div>
        @enderror
      </div>

      <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:6px;">
        <a href="{{ route('departments.index') }}" style="padding:9px 16px;border-radius:8px;background:#fff;border:1px solid #cbd5e1;color:#475569;text-decoration:none;font-weight:600;font-size:0.88rem;">
          {{ \App\Support\UiLocale::t('departments_page.back', 'Batal') }}
        </a>
        <button type="submit" style="padding:9px 20px;border-radius:8px;background:#1d4ed8;color:#fff;border:none;font-weight:600;cursor:pointer;font-size:0.88rem;">
          {{ \App\Support\UiLocale::t('departments_page.save', 'Simpan Perubahan') }}
        </button>
      </div>
    </form>

    <div style="margin-top:20px;padding-top:16px;border-top:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
      <div style="font-size:0.84rem;color:#475569;">
        {{ \App\Support\UiLocale::t('departments_page.status', 'Status') }}:
        <strong>{{ $department->is_active ? \App\Support\UiLocale::t('departments_page.active', 'Aktif') : \App\Support\UiLocale::t('departments_page.inactive', 'Nonaktif') }}</strong>
      </div>
      @if(!$department->is_active)
        <form method="POST" action="{{ route('departments.reactivate', $department->id) }}">
          @csrf
          <button type="submit" style="padding:8px 16px;background:#f0fdf4;color:#15803d;border:1px solid #bbf7d0;border-radius:8px;font-weight:600;cursor:pointer;font-size:0.84rem;">
            {{ \App\Support\UiLocale::t('departments_page.reactivate', 'Aktifkan Kembali') }}
          </button>
        </form>
      @endif
    </div>

  </div>
</div>
@endsection
