<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        DB::table('permissions')->updateOrInsert(['slug'=>'tests.assign'],['name'=>'تخصیص آزمون از اسکجول','group_key'=>'tests','group_name'=>'آزمون‌ها','description'=>'فعال‌سازی آزمون منتشرشده برای مراجع؛ بدون مشاهده پاسخ یا ویرایش آزمون','sort_order'=>291,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        $id=DB::table('permissions')->where('slug','tests.assign')->value('id');$role=DB::table('roles')->where('slug','secretary')->value('id');if($role&&$id)DB::table('permission_role')->insertOrIgnore(['role_id'=>$role,'permission_id'=>$id]);
    }
    public function down(): void {DB::table('permissions')->where('slug','tests.assign')->delete();}
};
