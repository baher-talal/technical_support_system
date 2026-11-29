{{-- نافذة استيراد Excel: $id, $title, $action, $template, $help (نص ثابت من القالب نفسه) --}}
<div class="modal fade" id="{{ $id }}" tabindex="-1"><div class="modal-dialog"><form class="modal-content" method="post" action="{{ $action }}" enctype="multipart/form-data">@csrf
 <div class="modal-header py-2"><h6 class="modal-title">{{ $title }}</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
 <div class="modal-body">
  <input type="file" name="file" class="form-control form-control-sm mb-2" accept=".xlsx,.xls,.csv" required>
  <div class="small text-body-secondary"><a href="{{ $template }}">تحميل القالب</a> — {!! $help !!}</div>
 </div>
 <div class="modal-footer py-2"><button class="btn btn-primary btn-sm">استيراد</button></div>
</form></div></div>
