<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * إضافة Subnet Mask و Default Gateway و Username و Password لجدول الأجهزة (أجهزة الشركة + Computer ERP System).
 * إضافة أعمدة فقط: لا حذف ولا تعديل لأي بيانات موجودة. كلمة المرور تُخزَّن مشفّرة (انظر Device::password).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $t) {
            if (!Schema::hasColumn('devices', 'subnet_mask')) $t->string('subnet_mask', 45)->nullable();
            if (!Schema::hasColumn('devices', 'default_gateway')) $t->string('default_gateway', 45)->nullable();
            if (!Schema::hasColumn('devices', 'username')) $t->string('username', 100)->nullable();
            if (!Schema::hasColumn('devices', 'password')) $t->text('password')->nullable();
        });
    }

    public function down(): void
    {
        $cols = array_values(array_filter(['subnet_mask', 'default_gateway', 'username', 'password'], fn ($c) => Schema::hasColumn('devices', $c)));
        if ($cols) Schema::table('devices', fn (Blueprint $t) => $t->dropColumn($cols));
    }
};
