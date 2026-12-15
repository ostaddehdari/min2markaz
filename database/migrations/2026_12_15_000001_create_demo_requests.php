<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('centres', fn(Blueprint $t) => $t->boolean('is_demo')->default(false)->index());
        Schema::create('demo_requests', function(Blueprint $t) {
            $t->id(); $t->string('name',120); $t->string('phone',20); $t->string('email',190)->nullable();
            $t->string('centre_name',150); $t->text('message')->nullable();
            $t->string('status',20)->default('pending')->index();
            $t->foreignId('centre_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('demo_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable(); $t->timestamps();
        });
    }
    public function down(): void {
        Schema::dropIfExists('demo_requests');
        Schema::table('centres', fn(Blueprint $t) => $t->dropColumn('is_demo'));
    }
};
