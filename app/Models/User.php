<?php
namespace App\Models;
use App\Models\Concerns\Auditable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable, Auditable;
    protected $guarded = [];
    protected $hidden = ['password', 'remember_token'];
    protected $casts = ['password' => 'hashed', 'is_active' => 'boolean'];
    private ?array $permCache = null;

    public function role() { return $this->belongsTo(Role::class); }
    /** الإدارة الرئيسية */
    public function department() { return $this->belongsTo(Department::class); }
    /** كل إدارات المستخدم (الرئيسية + الإضافية) */
    public function departments() { return $this->belongsToMany(Department::class, 'department_user')->withTimestamps(); }

    protected static function booted(): void
    {
        // الإدارة الرئيسية تدخل دائما ضمن إدارات المستخدم (حتى لو حُفظ من الـ seeder أو الاستيراد)
        static::saved(function (User $u) {
            if ($u->department_id && ($u->wasRecentlyCreated || $u->wasChanged('department_id'))) {
                $u->departments()->syncWithoutDetaching([$u->department_id]);
            }
        });
    }

    /** إدارات المستخدم: الرئيسية أولا ثم الباقي بالاسم */
    public function allDepartments(): \Illuminate\Support\Collection
    {
        $this->loadMissing('departments');
        $list = collect($this->departments->all());
        if ($this->department_id && !$list->contains('id', $this->department_id) && ($d = Department::find($this->department_id))) $list->push($d);
        $primary = $this->department_id;
        return $list->sortBy(fn ($d) => ($d->id === $primary ? '0' : '1') . $d->name)->values();
    }

    /** @return int[] */
    public function departmentIds(): array
    {
        return $this->allDepartments()->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    /** المستخدمون المنتمون لإدارة (رئيسية أو إضافية) */
    public function scopeInDepartment($q, int $departmentId)
    {
        return $q->where(fn ($w) => $w->where('users.department_id', $departmentId)
            ->orWhereHas('departments', fn ($d) => $d->where('departments.id', $departmentId)));
    }

    /**
     * يرتّب الإدارة الرئيسية والإضافية: يحذف التكرار، وإن لم تُحدَّد رئيسية تصبح أول إضافية هي الرئيسية.
     * @return array{0: ?int, 1: int[]}  [الرئيسية, كل الإدارات]
     */
    public static function normalizeDepartments(?int $primary, array $extra): array
    {
        $extra = array_values(array_unique(array_map('intval', array_filter($extra))));
        $extra = array_values(array_diff($extra, [$primary]));
        if (!$primary && $extra) $primary = array_shift($extra);
        return [$primary ?: null, array_values(array_filter(array_merge([$primary], $extra)))];
    }

    /** تصفية قائمة المستخدمين: q (اسم/بريد/هاتف/اسم إدارة)، role_id، department_id، sector_id، status (active|inactive) */
    public function scopeApplyFilters($q, array $f)
    {
        $has = fn ($k) => isset($f[$k]) && is_scalar($f[$k]) && trim((string) $f[$k]) !== '';
        if ($has('q')) {
            $like = '%' . addcslashes(trim((string) $f['q']), '%_\\') . '%';
            $q->where(fn ($w) => $w->where('users.name', 'like', $like)->orWhere('users.email', 'like', $like)->orWhere('users.phone', 'like', $like)
                ->orWhereHas('departments', fn ($d) => $d->where('departments.name', 'like', $like))
                ->orWhereHas('department', fn ($d) => $d->where('departments.name', 'like', $like)));
        }
        if ($has('role_id')) $q->where('users.role_id', $f['role_id']);
        if ($has('department_id')) $q->inDepartment((int) $f['department_id']);
        if ($has('sector_id')) {
            $sid = $f['sector_id'];
            $q->where(fn ($w) => $w->whereHas('department', fn ($d) => $d->where('departments.sector_id', $sid))
                ->orWhereHas('departments', fn ($d) => $d->where('departments.sector_id', $sid)));
        }
        if ($has('status') && in_array($f['status'], ['active', 'inactive'], true)) $q->where('users.is_active', $f['status'] === 'active');
        return $q;
    }

    public function getWhatsappNumberAttribute(): ?string
    {
        $n = preg_replace('/\D+/', '', (string) $this->phone);
        if ($n === '') return null;
        if (str_starts_with($n, '00')) return substr($n, 2);
        if (str_starts_with($n, '0')) return config('helpdesk.country_code', '20') . substr($n, 1);
        return strlen($n) <= 10 ? config('helpdesk.country_code', '20') . $n : $n;
    }

    public function permissionOverrides() { return $this->belongsToMany(Permission::class)->withPivot('granted'); }

    public function scopeWithPermission($q, string $key)
    {
        return $q->where('is_active', true)->where(function ($w) use ($key) {
            $w->whereHas('role', fn ($r) => $r->where('slug', 'admin'))
              ->orWhere(fn ($x) => $x->whereHas('role.permissions', fn ($p) => $p->where('key', $key))
                    ->whereDoesntHave('permissionOverrides', fn ($p) => $p->where('key', $key)->where('permission_user.granted', false)))
              ->orWhereHas('permissionOverrides', fn ($p) => $p->where('key', $key)->where('permission_user.granted', true));
        });
    }

    /** صلاحيات الدور مع استثناءات المستخدم (إضافة/سحب) */
    public function effectivePermissions(): array
    {
        $base = $this->role?->permissions()->pluck('key')->all() ?? [];
        foreach ($this->permissionOverrides as $p) {
            if ($p->pivot->granted) $base[] = $p->key;
            else $base = array_diff($base, [$p->key]);
        }
        return array_values(array_unique($base));
    }

    public function hasPermission(string $key): bool
    {
        if ($this->role?->slug === 'admin') return true;
        $this->permCache ??= $this->effectivePermissions();
        return in_array($key, $this->permCache, true);
    }
}
