<?php
namespace App\Console\Commands;

use App\Models\Device;
use App\Support\Audit;
use Illuminate\Console\Command;

/**
 * قبل إضافة حقلي Username/Password كانت بيانات الدخول تُكتب داخل «ملاحظات» الجهاز (مثل: Username: 33 / Password: 1234).
 * هذا الأمر ينسخها إلى الحقلين الجديدين (مشفّرة). الافتراضي معاينة فقط دون أي كتابة.
 *
 *   php artisan devices:extract-credentials            (معاينة)
 *   php artisan devices:extract-credentials --apply    (تنفيذ: لا يلمس إلا الأجهزة التي حقولها فارغة، والملاحظات تبقى كما هي)
 *   php artisan devices:extract-credentials --apply --strip-notes   (وحذف سطور الدخول من الملاحظات بعد نسخها)
 */
class ExtractDeviceCredentials extends Command
{
    protected $signature = 'devices:extract-credentials {--apply : تنفيذ النسخ فعليا} {--strip-notes : حذف سطور Username/Password من الملاحظات بعد نسخها}';
    protected $description = 'نسخ Username/Password المكتوبة في ملاحظات الأجهزة إلى الحقلين الجديدين';

    // «Username: 36 Password: 1234» في سطر واحد أو في سطرين
    private const BOTH_RE = '/(?:username|user\s*name|user|اسم المستخدم|المستخدم)\s*[:：=]\s*(\S+)\s+(?:password|pass|pwd|كلمة المرور|كلمه المرور|الباسورد)\s*[:：=]\s*(\S+)/iu';
    private const USER_RE = '/^[ \t]*(?:username|user name|user|اسم المستخدم|المستخدم)[ \t]*[:：=][ \t]*(.+?)[ \t\r]*$/imu';
    private const PASS_RE = '/^[ \t]*(?:password|pass|pwd|كلمة المرور|كلمه المرور|الباسورد)[ \t]*[:：=][ \t]*(.+?)[ \t\r]*$/imu';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $strip = (bool) $this->option('strip-notes');
        $found = 0; $changed = 0;

        Audit::$muted = true;
        try {
            Device::whereNotNull('notes')->where('notes', '!=', '')->orderBy('id')->each(function (Device $d) use ($apply, $strip, &$found, &$changed) {
                if (preg_match(self::BOTH_RE, $d->notes, $m)) {
                    [$user, $pass, $patterns] = [trim($m[1]), trim($m[2]), [self::BOTH_RE]];
                } else { // اسم المستخدم أو كلمة المرور فقط، أو كلٌّ في سطر بصيغة مختلفة
                    preg_match(self::USER_RE, $d->notes, $u);
                    preg_match(self::PASS_RE, $d->notes, $p);
                    [$user, $pass, $patterns] = [trim($u[1] ?? ''), trim($p[1] ?? ''), [self::USER_RE, self::PASS_RE]];
                }
                if ($user === '' && $pass === '') return;
                $found++;

                $set = [];
                if ($user !== '' && blank($d->username)) $set['username'] = mb_substr($user, 0, 100);
                if ($pass !== '' && !$d->hasPassword()) $set['password'] = mb_substr($pass, 0, 255);
                if (!$set && !$strip) { $this->line("#{$d->id} {$d->name}: الحقول مليئة بالفعل، تخطي"); return; }

                $this->line(($apply ? 'تم' : 'سيتم') . " #{$d->id} {$d->name}: username=" . ($set['username'] ?? '—') . ' password=' . (isset($set['password']) ? '••••' : '—'));
                if (!$apply) return;

                if ($strip) {
                    $notes = preg_replace($patterns, '', $d->notes);
                    $d->notes = trim(preg_replace("/(\r?\n){2,}/", "\n", $notes)) ?: null;
                }
                $d->forceFill($set)->saveQuietly();
                $changed++;
            });
        } finally { Audit::$muted = false; }

        if ($apply) Audit::log('devices.credentials_extracted', null, ['found' => $found, 'updated' => $changed, 'notes_stripped' => $strip]);
        $this->info("أجهزة فيها بيانات دخول في الملاحظات: $found" . ($apply ? "، تم تحديث: $changed" : ' (معاينة فقط — أضف --apply للتنفيذ)'));
        return self::SUCCESS;
    }
}
