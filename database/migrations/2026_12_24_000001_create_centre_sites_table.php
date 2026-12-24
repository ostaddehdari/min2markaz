<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('centre_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('centre_id')->constrained('centres')->restrictOnDelete();
            $table->string('slug', 80)->unique();
            $table->string('status', 16)->default('draft')->index();
            $table->json('settings')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['centre_id','status']);
        });
    }
    public function down(): void { Schema::dropIfExists('centre_sites'); }
};
