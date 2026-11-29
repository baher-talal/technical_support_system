<?php
namespace App\Models;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class Device extends Model {
    use Auditable;
    protected $guarded = [];
    protected $hidden = ['password'];

    public function department() { return $this->belongsTo(Department::class); }
    public function tickets() { return $this->hasMany(Ticket::class); }
    public function employee() { return $this->belongsTo(User::class, 'user_id'); }

    /**
     * كلمة مرور الجهاز تُخزَّن مشفّرة (APP_KEY) وليست مجزّأة، لأن الفريق يحتاج قراءتها.
     * إن تعذّر فك التشفير (تغيّر APP_KEY مثلا) تُرجَع null بدل إيقاف الصفحة.
     */
    protected function password(): Attribute
    {
        return Attribute::make(
            get: function ($v) {
                if ($v === null || $v === '') return null;
                try { return Crypt::decryptString($v); } catch (\Throwable) { return null; }
            },
            set: fn ($v) => blank($v) ? null : Crypt::encryptString((string) $v),
        );
    }

    public function hasPassword(): bool { return filled($this->getRawOriginal('password')); }

    /** Subnet Mask صالح: أربع خانات ثنائية متصلة (1111...0000) مثل 255.255.255.0 */
    public static function isValidMask(string $v): bool
    {
        if (!filter_var($v, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) return false;
        $n = ip2long($v);
        if ($n === false) return false;
        $inv = (~$n) & 0xFFFFFFFF;
        return ($inv & ($inv + 1)) === 0;
    }
}
