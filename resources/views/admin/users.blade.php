@extends('layouts.app')
@section('content')
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3"><h4 class="fw-bold mb-0">المستخدمون <span class="badge text-bg-secondary fs-6">{{ $users->total() }}</span></h4>
  <div class="d-flex gap-1 flex-wrap">
    <a class="btn btn-outline-success btn-sm" href="{{ route('admin.users.export', request()->query()) }}"><i class="bi bi-file-earmark-excel"></i> تصدير</a>
    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#impUsers"><i class="bi bi-upload"></i> استيراد</button>
    <a href="{{ route('admin.users.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> مستخدم جديد</a>
  </div></div>
<form class="row g-2 mb-3" method="get">
  <div class="col-md-3"><input class="form-control form-control-sm" name="q" value="{{ request('q') }}" placeholder="بحث: اسم / بريد / هاتف / إدارة"></div>
  <div class="col-md-2"><select name="department_id" class="form-select form-select-sm"><option value="">كل الإدارات</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected(request('department_id')==$d->id)>{{ $d->name }}</option>@endforeach</select></div>
  <div class="col-md-2"><select name="sector_id" class="form-select form-select-sm"><option value="">كل القطاعات</option>@foreach($sectors as $s)<option value="{{ $s->id }}" @selected(request('sector_id')==$s->id)>{{ $s->name }}</option>@endforeach</select></div>
  <div class="col-md-2"><select name="role_id" class="form-select form-select-sm"><option value="">كل الأدوار</option>@foreach($roles as $r)<option value="{{ $r->id }}" @selected(request('role_id')==$r->id)>{{ $r->name }}</option>@endforeach</select></div>
  <div class="col-md-1"><select name="status" class="form-select form-select-sm"><option value="">الكل</option><option value="active" @selected(request('status')==='active')>نشط</option><option value="inactive" @selected(request('status')==='inactive')>معطل</option></select></div>
  <div class="col-md-1"><button class="btn btn-outline-primary btn-sm w-100">بحث</button></div>
  @if(request()->hasAny(['q','department_id','sector_id','role_id','status']))<div class="col-md-1"><a href="{{ route('admin.users') }}" class="btn btn-outline-secondary btn-sm w-100">مسح</a></div>@endif
</form>
<div class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
<thead><tr><th>الاسم</th><th>البريد</th><th>الدور</th><th>الإدارات</th><th>الحالة</th><th></th></tr></thead><tbody>
@forelse($users as $x)<tr><td>{{ $x->name }}</td><td>{{ $x->email }}</td><td>{{ $x->role?->name }} @if($x->permission_overrides_count)<span class="badge text-bg-info">صلاحيات مخصصة</span>@endif</td>
<td>@foreach($x->allDepartments() as $d)<span class="badge {{ $d->id === $x->department_id ? 'text-bg-primary' : 'text-bg-light border' }}" title="{{ $d->id === $x->department_id ? 'الإدارة الرئيسية' : 'إدارة إضافية' }}">{{ $d->name }}</span> @endforeach</td>
<td><span class="badge text-bg-{{ $x->is_active ? 'success':'secondary' }}">{{ $x->is_active ? 'نشط':'معطل' }}</span></td>
<td class="text-nowrap"><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.users.edit',$x) }}"><i class="bi bi-pencil"></i></a>
@if($x->is_active && $x->id!==auth()->id())<form class="d-inline" method="post" action="{{ route('admin.users.destroy',$x) }}" onsubmit="return confirm('تعطيل المستخدم؟')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="bi bi-person-slash"></i></button></form>@endif</td></tr>
@empty<tr><td colspan="6" class="text-center text-body-secondary py-4">لا يوجد مستخدمون مطابقون</td></tr>@endforelse
</tbody></table></div><div class="card-footer">{{ $users->links() }}</div></div>
@include('partials.import-modal', ['id' => 'impUsers', 'title' => 'استيراد المستخدمين من Excel', 'action' => route('admin.users.import'), 'template' => route('admin.users.template'),
  'help' => 'الأعمدة: «الاسم» و«البريد» و«الدور» (اسم الدور) و«الإدارة الرئيسية» و«إدارات إضافية» (أسماء مفصولة بفاصلة) و«الهاتف» و«الحالة» (نشط/معطل) و«كلمة المرور».<br>المطابقة بالبريد: الموجود يُحدَّث (الخلية الفارغة = بدون تغيير) وغير الموجود يُنشأ، وللمستخدم الجديد الاسم والدور وكلمة المرور (8 أحرف على الأقل) مطلوبة. كلمات المرور لا تُصدَّر. اكتب الهاتف كنص حتى لا يضيع الصفر الأول. الصفوف الخاطئة تُتخطى مع عرض أسبابها.'])
@endsection
