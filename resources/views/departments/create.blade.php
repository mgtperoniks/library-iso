@extends('layouts.iso')

@section('title', \App\Support\UiLocale::t('departments_page.create_title', 'Tambah Departemen'))

@section('content')
<div style="max-width:720px;margin:0 auto;padding:0;box-sizing:border-box;">
  <div style="background:#fff;border-radius:16px;padding:24px;box-shadow:0 8px 24px rgba(20,40,80,0.04);">

    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:18px;flex-wrap:wrap;gap:10px;">
      <h2 style="margin:0;font-size:1.3rem;font-weight:700;color:#0f172a;">
        {{ \App\Support\UiLocale::t('departments_page.create_title', 'Tambah Departemen') }}
      </h2>
      <a href="{{ route('departments.index') }}" style="padding:7px 14px;border-radius:999px;background:#f1f5f9;color:#475569;text-decoration:none;font-weight:600;font-size:0.84rem;">
        {{ \App\Support\UiLocale::t('departments_page.back', 'Kembali') }}
      </a>
    </div>

    <form method="POST" action="{{ route('departments.store') }}" style="display:grid;gap:14px;">
      @csrf

      <div>
        <label style="display:block;font-size:0.82rem;font-weight:600;color:#334155;margin-bottom:4px;">
          {{ \App\Support\UiLocale::t('departments_page.code_label', 'Kode Departemen') }} <span style="color:#ef4444;">*</span>
        </label>
        <input type="text" name="code" value="{{ old('code') }}" maxlength="50" required
               placeholder="QA, PRD-FL, GUD-BHN"
               style="width:100%;height:42px;padding:0 12px;border:1px solid #cbd5e1;border-radius:8px;font-size:0.9rem;box-sizing:border-box;text-transform:uppercase;">
        <div style="font-size:0.76rem;color:#64748b;margin-top:4px;">
          {{ \App\Support\UiLocale::t('departments_page.code_help', 'Kode bersifat permanen setelah dibuat (huruf kapital, angka, tanda hubung -, spasi, atau &).') }}
        </div>
        @error('code')
          <div style="color:#dc2626;font-size:0.78rem;margin-top:4px;">{{ $message }}</div>
        @enderror
      </div>

      <div>
        <label style="display:block;font-size:0.82rem;font-weight:600;color:#334155;margin-bottom:4px;">
          {{ \App\Support\UiLocale::t('departments_page.dept_name', 'Nama Departemen') }} <span style="color:#ef4444;">*</span>
        </label>
        <input type="text" name="name" value="{{ old('name') }}" maxlength="255" required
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
            <option value="{{ $u->id }}" {{ (string) old('manager_id') === (string) $u->id ? 'selected' : '' }}>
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
                  style="width:100%;padding:10px 12px;border:1px solid #cbd5e1;border-radius:8px;font-size:0.9rem;box-sizing:border-box;">{{ old('description') }}</textarea>
        @error('description')
          <div style="color:#dc2626;font-size:0.78rem;margin-top:4px;">{{ $message }}</div>
        @enderror
      </div>

      <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:6px;">
        <a href="{{ route('departments.index') }}" style="padding:9px 16px;border-radius:8px;background:#fff;border:1px solid #cbd5e1;color:#475569;text-decoration:none;font-weight:600;font-size:0.88rem;">
          {{ \App\Support\UiLocale::t('departments_page.back', 'Batal') }}
        </a>
        <button type="submit" style="padding:9px 20px;border-radius:8px;background:#1d4ed8;color:#fff;border:none;font-weight:600;cursor:pointer;font-size:0.88rem;">
          {{ \App\Support\UiLocale::t('departments_page.save', 'Simpan Departemen') }}
        </button>
      </div>
    </form>

  </div>
</div>
@endsection
