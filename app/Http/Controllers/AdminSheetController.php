<?php
namespace App\Http\Controllers;

use App\Models\{Department, Role, Sector, User};
use App\Support\{Audit, SheetImport, XlsxExport};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** تصدير/استيراد Excel للإدارات والقطاعات والمستخدمين (صلاحية users.manage) */
class AdminSheetController extends Controller
{
    private const DEPT_COLS = ['name' => 'الإدارة', 'sector' => 'القطاع', 'building' => 'المبنى', 'floor' => 'الدور', 'room_number' => 'رقم الغرفة'];
    private const SECTOR_COLS = ['name' => 'القطاع', 'head_email' => 'بريد رئيس القطاع', 'departments' => 'الإدارات'];
    private const USER_COLS = [
        'name' => 'الاسم', 'email' => 'البريد', 'phone' => 'الهاتف', 'role' => 'الدور', 'department' => 'الإدارة الرئيسية',
        'extra_departments' => 'إدارات إضافية', 'status' => 'الحالة', 'password' => 'كلمة المرور',
    ];
    private const ACTIVE = ['نشط', 'فعال', 'مفعل', 'active', 'enabled', '1', 'yes', 'true', 'نعم'];
    private const INACTIVE = ['معطل', 'غير نشط', 'موقوف', 'inactive', 'disabled', '0', 'no', 'false', 'لا'];

    private function key(?string $s): string { return mb_strtolower(trim((string) $s)); }

    private function readFile(Request $r, array $cols, array $required): array|\Illuminate\Http\RedirectResponse
    {
        $r->validate(['file' => 'required|file|mimes:xlsx,xls,csv,txt|max:5120']);
        try {
            return SheetImport::read($r->file('file'), $cols, $required);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
    }

    private function done(string $what, int $created, int $updated, array $errors)
    {
        $back = back()->with('ok', "تم الاستيراد: $created $what جديد، $updated محدّث" . ($errors ? '، وتخطي ' . count($errors) . ' صف' : ''));
        if ($errors) $back->with('warn', implode("\n", array_slice($errors, 0, 15)) . (count($errors) > 15 ? "\n... و" . (count($errors) - 15) . ' أخطاء أخرى' : ''));
        return $back;
    }

    // ================= الإدارات =================
    public function departmentsExport()
    {
        $rows = Department::with('sector')->withCount(['members as users_count', 'devices as devices_count' => fn ($q) => $q->where('type', 'company')])
            ->orderBy('building')->orderBy('name')->get()
            ->map(fn ($d) => [$d->name, $d->sector?->name, $d->building, $d->floor, $d->room_number, $d->users_count, $d->devices_count]);
        // آخر عمودين للعرض فقط ويتجاهلهما الاستيراد
        return XlsxExport::download('departments-' . date('Ymd-His') . '.xlsx', array_merge(array_values(self::DEPT_COLS), ['عدد الموظفين', 'عدد الأجهزة']), $rows, 'Departments');
    }

    public function departmentsTemplate()
    {
        return XlsxExport::download('departments-template.xlsx', array_values(self::DEPT_COLS), [], 'Departments');
    }

    public function departmentsImport(Request $r)
    {
        $data = $this->readFile($r, self::DEPT_COLS, ['name']);
        if (!is_array($data)) return $data;

        $sectors = Sector::all()->keyBy(fn ($s) => $this->key($s->name));
        $depts = Department::all()->keyBy(fn ($d) => $this->key($d->name));
        $buildings = array_keys(config('helpdesk.buildings'));
        $created = $updated = 0; $errors = [];

        Audit::$muted = true; // نسجّل ملخص الاستيراد بدل كل صف
        try {
            DB::transaction(function () use ($data, $sectors, &$depts, $buildings, &$created, &$updated, &$errors) {
                foreach ($data['rows'] as $row) {
                    $line = $row['_line']; $name = $row['name'];
                    if ($name === '' || mb_strlen($name) > 100) { $errors[] = "سطر $line: اسم الإدارة فارغ أو أطول من 100 حرف"; continue; }
                    $p = [];
                    if (($row['sector'] ?? '') !== '') {
                        $s = $sectors[$this->key($row['sector'])] ?? null;
                        if (!$s) { $errors[] = "سطر $line: القطاع «{$row['sector']}» غير موجود"; continue; }
                        $p['sector_id'] = $s->id;
                    }
                    $b = strtoupper($row['building'] ?? '');
                    if ($b !== '') {
                        if (!in_array($b, $buildings, true)) { $errors[] = "سطر $line: المبنى «{$row['building']}» غير صالح (" . implode('/', $buildings) . ')'; continue; }
                        $p['building'] = $b;
                    }
                    foreach (['floor', 'room_number'] as $k) if (($row[$k] ?? '') !== '') $p[$k] = mb_substr($row[$k], 0, 30);

                    $existing = $depts[$this->key($name)] ?? null;
                    if ($existing) { if ($p) $existing->update($p); $updated++; continue; } // الخلية الفارغة = بدون تغيير
                    foreach (['building', 'floor', 'room_number'] as $k) {
                        if (empty($p[$k])) { $errors[] = "سطر $line: «{$name}» إدارة جديدة وتحتاج المبنى والدور ورقم الغرفة"; continue 2; }
                    }
                    $depts[$this->key($name)] = Department::create(['name' => $name] + $p);
                    $created++;
                }
            });
        } finally { Audit::$muted = false; }

        Audit::log('departments.imported', null, ['created' => $created, 'updated' => $updated, 'skipped' => count($errors)]);
        return $this->done('إدارة', $created, $updated, $errors);
    }

    // ================= القطاعات =================
    public function sectorsExport()
    {
        $rows = Sector::with(['head', 'departments'])->orderBy('name')->get()
            ->map(fn ($s) => [$s->name, $s->head?->email, $s->departments->pluck('name')->sort()->join('، '), $s->head?->name]);
        return XlsxExport::download('sectors-' . date('Ymd-His') . '.xlsx', array_merge(array_values(self::SECTOR_COLS), ['اسم رئيس القطاع']), $rows, 'Sectors');
    }

    public function sectorsTemplate()
    {
        return XlsxExport::download('sectors-template.xlsx', array_values(self::SECTOR_COLS), [], 'Sectors');
    }

    public function sectorsImport(Request $r)
    {
        $data = $this->readFile($r, self::SECTOR_COLS, ['name']);
        if (!is_array($data)) return $data;

        $sectors = Sector::all()->keyBy(fn ($s) => $this->key($s->name));
        $depts = Department::all()->keyBy(fn ($d) => $this->key($d->name));
        $heads = User::where('is_active', true)->get(['id', 'email'])->keyBy(fn ($u) => $this->key($u->email));
        $created = $updated = 0; $errors = [];

        Audit::$muted = true;
        try {
            DB::transaction(function () use ($data, &$sectors, $depts, $heads, &$created, &$updated, &$errors) {
                foreach ($data['rows'] as $row) {
                    $line = $row['_line']; $name = $row['name'];
                    if ($name === '' || mb_strlen($name) > 100) { $errors[] = "سطر $line: اسم القطاع فارغ أو أطول من 100 حرف"; continue; }
                    $p = [];
                    if (($row['head_email'] ?? '') !== '') {
                        $h = $heads[$this->key($row['head_email'])] ?? null;
                        if (!$h) { $errors[] = "سطر $line: رئيس القطاع «{$row['head_email']}» غير موجود أو معطل"; continue; }
                        $p['head_id'] = $h->id;
                    }
                    $deptIds = null; // null = بدون تغيير
                    if (($row['departments'] ?? '') !== '') {
                        $deptIds = [];
                        foreach (SheetImport::split($row['departments']) as $dn) {
                            $d = $depts[$this->key($dn)] ?? null;
                            if (!$d) { $errors[] = "سطر $line: الإدارة «{$dn}» غير موجودة"; continue 2; }
                            $deptIds[] = $d->id;
                        }
                        $deptIds = array_values(array_unique($deptIds));
                    }
                    $sector = $sectors[$this->key($name)] ?? null;
                    if ($sector) { if ($p) $sector->update($p); $updated++; }
                    else { $sector = $sectors[$this->key($name)] = Sector::create(['name' => $name] + $p); $created++; }
                    if ($deptIds !== null) { // نفس سلوك شاشة القطاع: الإدارات المذكورة فقط تتبع القطاع
                        Department::where('sector_id', $sector->id)->whereNotIn('id', $deptIds)->update(['sector_id' => null]);
                        Department::whereIn('id', $deptIds)->update(['sector_id' => $sector->id]);
                    }
                }
            });
        } finally { Audit::$muted = false; }

        Audit::log('sectors.imported', null, ['created' => $created, 'updated' => $updated, 'skipped' => count($errors)]);
        return $this->done('قطاع', $created, $updated, $errors);
    }

    // ================= المستخدمون =================
    public function usersExport(Request $r)
    {
        $rows = User::with(['role', 'department', 'departments'])->applyFilters($r->all())->orderBy('name')->limit(10000)->get()
            ->map(fn ($u) => [
                $u->name, $u->email, $u->phone, $u->role?->name, $u->department?->name,
                $u->allDepartments()->where('id', '!=', $u->department_id)->pluck('name')->join('، '), $u->is_active ? 'نشط' : 'معطل',
            ]);
        // كلمات المرور لا تُصدَّر
        return XlsxExport::download('users-' . date('Ymd-His') . '.xlsx', array_values(array_diff_key(self::USER_COLS, ['password' => 1])), $rows, 'Users');
    }

    public function usersTemplate()
    {
        return XlsxExport::download('users-template.xlsx', array_values(self::USER_COLS), [], 'Users');
    }

    public function usersImport(Request $r)
    {
        $data = $this->readFile($r, self::USER_COLS, ['email']);
        if (!is_array($data)) return $data;

        $roles = [];
        foreach (Role::all() as $ro) { $roles[$this->key($ro->name)] = $ro; $roles[$this->key($ro->slug)] = $ro; }
        $depts = Department::all()->keyBy(fn ($d) => $this->key($d->name));
        $users = User::with('departments')->get()->keyBy(fn ($u) => $this->key($u->email));
        $adminRoleId = Role::where('slug', 'admin')->value('id');
        $actor = auth()->user();
        $actorIsAdmin = $actor->role?->slug === 'admin';
        $created = $updated = 0; $errors = [];

        Audit::$muted = true;
        try {
            DB::transaction(function () use ($data, $roles, $depts, &$users, $adminRoleId, $actor, $actorIsAdmin, &$created, &$updated, &$errors) {
                foreach ($data['rows'] as $row) {
                    $line = $row['_line'];
                    $email = $this->key($row['email']);
                    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) { $errors[] = "سطر $line: البريد غير صالح ($email)"; continue; }
                    $existing = $users[$email] ?? null;
                    $p = [];

                    $name = $row['name'] ?? '';
                    if ($name !== '') { if (mb_strlen($name) > 100) { $errors[] = "سطر $line: الاسم أطول من 100 حرف"; continue; } $p['name'] = $name; }
                    elseif (!$existing) { $errors[] = "سطر $line: الاسم مطلوب للمستخدم الجديد"; continue; }

                    $roleCell = $row['role'] ?? '';
                    if ($roleCell !== '') {
                        $ro = $roles[$this->key($roleCell)] ?? null;
                        if (!$ro) { $errors[] = "سطر $line: الدور «{$roleCell}» غير موجود"; continue; }
                        $p['role_id'] = $ro->id;
                    } elseif (!$existing) { $errors[] = "سطر $line: الدور مطلوب للمستخدم الجديد"; continue; }
                    // فقط مدير النظام يتعامل مع حسابات مدير النظام (نفس قيد شاشة المستخدم)
                    if (!$actorIsAdmin && (($p['role_id'] ?? null) === $adminRoleId || ($existing && $existing->role_id === $adminRoleId))) {
                        $errors[] = "سطر $line: التعامل مع حسابات مدير النظام لمدير النظام فقط"; continue;
                    }

                    $phone = $row['phone'] ?? '';
                    if ($phone !== '') { if (mb_strlen($phone) > 30) { $errors[] = "سطر $line: الهاتف أطول من 30"; continue; } $p['phone'] = $phone; }

                    $st = $this->key($row['status'] ?? '');
                    if ($st !== '') {
                        if (in_array($st, self::ACTIVE, true)) $p['is_active'] = true;
                        elseif (in_array($st, self::INACTIVE, true)) $p['is_active'] = false;
                        else { $errors[] = "سطر $line: الحالة «{$row['status']}» غير مفهومة (نشط / معطل)"; continue; }
                        if ($existing && $existing->id === $actor->id && !$p['is_active']) { $errors[] = "سطر $line: لا يمكنك تعطيل حسابك"; continue; }
                    }

                    $pw = $row['password'] ?? '';
                    if ($pw !== '' && mb_strlen($pw) < 8) { $errors[] = "سطر $line: كلمة المرور أقل من 8 أحرف"; continue; }
                    if (!$existing && $pw === '') { $errors[] = "سطر $line: كلمة المرور مطلوبة للمستخدم الجديد (8 أحرف على الأقل)"; continue; }

                    // الإدارات: الخلية غير الموجودة/الفارغة = بدون تغيير
                    $primary = null; $extras = null; $touch = false;
                    if (($row['department'] ?? '') !== '') {
                        $d = $depts[$this->key($row['department'])] ?? null;
                        if (!$d) { $errors[] = "سطر $line: الإدارة «{$row['department']}» غير موجودة"; continue; }
                        $primary = $d->id; $touch = true;
                    }
                    if (($row['extra_departments'] ?? '') !== '') {
                        $extras = [];
                        foreach (SheetImport::split($row['extra_departments']) as $dn) {
                            $d = $depts[$this->key($dn)] ?? null;
                            if (!$d) { $errors[] = "سطر $line: الإدارة الإضافية «{$dn}» غير موجودة"; continue 2; }
                            $extras[] = $d->id;
                        }
                        $touch = true;
                    }
                    $deptIds = [];
                    if ($touch) {
                        $curPrimary = $existing?->department_id;
                        $curExtra = $existing ? array_values(array_diff($existing->departmentIds(), [$curPrimary])) : [];
                        [$prim, $deptIds] = User::normalizeDepartments($primary ?? $curPrimary, $extras ?? $curExtra);
                        $p['department_id'] = $prim;
                    }

                    if ($existing) {
                        $existing->update($p + ($pw !== '' ? ['password' => $pw] : []));
                        $user = $existing; $updated++;
                    } else {
                        $user = User::create($p + ['email' => $email, 'password' => $pw] + ['is_active' => $p['is_active'] ?? true]);
                        $users[$email] = $user; $created++;
                    }
                    if ($touch) { $user->departments()->sync($deptIds); $user->unsetRelation('departments'); }
                }
            });
        } finally { Audit::$muted = false; }

        Audit::log('users.imported', null, ['created' => $created, 'updated' => $updated, 'skipped' => count($errors)]);
        return $this->done('مستخدم', $created, $updated, $errors);
    }
}
