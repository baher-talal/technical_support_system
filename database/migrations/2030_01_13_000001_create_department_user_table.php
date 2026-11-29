<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ربط المستخدم بأكثر من إدارة بنفس الحساب والبريد.
 * users.department_id يبقى «الإدارة الرئيسية»، وهذا الجدول يضم كل إدارات المستخدم (الرئيسية + الإضافية).
 * ينسخ الإدارة الحالية لكل مستخدم إلى الجدول الجديد، دون المساس بأي بيانات موجودة.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('department_user')) {
            Schema::create('department_user', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->constrained()->cascadeOnDelete();
                $t->foreignId('department_id')->constrained()->cascadeOnDelete();
                $t->timestamps();
                $t->unique(['user_id', 'department_id']);
            });
        }

        DB::table('users')->whereNotNull('department_id')->orderBy('id')->chunkById(500, function ($users) {
            $now = now();
            DB::table('department_user')->insertOrIgnore($users->map(fn ($u) => [
                'user_id' => $u->id, 'department_id' => $u->department_id, 'created_at' => $now, 'updated_at' => $now,
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('department_user');
    }
};
