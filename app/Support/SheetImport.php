<?php
namespace App\Support;

use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;

/** قراءة ملفات Excel/CSV للاستيراد: الأعمدة تُعرَف بعناوينها (أو أسماء مفاتيحها) وليس بترتيبها */
class SheetImport
{
    /**
     * @param array<string,string> $columns  المفتاح => عنوان العمود
     * @param string[] $required             مفاتيح الأعمدة التي يجب وجودها في الملف
     * @return array{rows: array<int,array<string,string>>, present: string[]}  كل صف: القيم (نصوص مقصوصة) + _line رقم السطر في الملف
     * @throws \InvalidArgumentException برسالة تُعرض للمستخدم
     */
    public static function read(UploadedFile $file, array $columns, array $required, int $max = 5000): array
    {
        try {
            $sheet = IOFactory::load($file->getRealPath())->getActiveSheet()->toArray(null, true, false, false);
        } catch (\Throwable $e) {
            throw new \InvalidArgumentException('تعذر قراءة الملف، تأكد أنه ملف Excel صحيح');
        }
        $header = array_shift($sheet) ?? [];

        $map = [];
        foreach ($columns as $k => $label) { $map[self::norm($label)] = $k; $map[self::norm($k)] = $k; }
        $idx = [];
        foreach ($header as $i => $h) {
            $k = $map[self::norm((string) $h)] ?? null;
            if ($k !== null && !isset($idx[$k])) $idx[$k] = $i;
        }
        $missing = array_diff($required, array_keys($idx));
        if ($missing) {
            throw new \InvalidArgumentException('الملف ينقصه العمود: «' . implode('» و«', array_map(fn ($k) => $columns[$k], $missing)) . '». حمّل القالب واستخدمه.');
        }
        if (count($sheet) > $max) throw new \InvalidArgumentException("الحد الأقصى $max صف في الملف الواحد");

        $rows = [];
        foreach ($sheet as $i => $row) {
            $vals = [];
            foreach ($idx as $k => $c) $vals[$k] = trim((string) ($row[$c] ?? ''));
            if (!array_filter($vals, fn ($v) => $v !== '')) continue;
            $vals['_line'] = $i + 2;
            $rows[] = $vals;
        }
        return ['rows' => $rows, 'present' => array_keys($idx)];
    }

    /** يقسم خلية قائمة (أسماء مفصولة بفاصلة أو فاصلة منقوطة أو سطر جديد) */
    public static function split(string $v): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[,،;؛\r\n]+/u', $v)), fn ($x) => $x !== ''));
    }

    private static function norm(string $s): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $s)));
    }
}
