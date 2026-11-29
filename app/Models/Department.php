<?php
namespace App\Models;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
class Department extends Model {
    use Auditable;
    protected $guarded = [];
    public function sector() { return $this->belongsTo(Sector::class); }
    /** مستخدمو الإدارة كإدارة رئيسية فقط */
    public function users() { return $this->hasMany(User::class); }
    /** كل أعضاء الإدارة (رئيسية أو إضافية) */
    public function members() { return $this->belongsToMany(User::class, 'department_user')->withTimestamps(); }
    public function devices() { return $this->hasMany(Device::class); }
    public function tickets() { return $this->hasMany(Ticket::class); }
    public function getLocationAttribute(): string
    {
        return $this->building ? "مبنى {$this->building} - الدور {$this->floor} - غرفة {$this->room_number}" : '—';
    }
}
