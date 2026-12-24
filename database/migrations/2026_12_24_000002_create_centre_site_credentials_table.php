<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('centre_site_credentials', function(Blueprint $table){
            $table->id();
            $table->foreignId('centre_site_id')->unique()->constrained('centre_sites')->cascadeOnDelete();
            $table->string('domain',253)->unique();
            $table->string('challenge_hash',64)->nullable();
            $table->timestamp('challenge_expires_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('token_hash',64)->nullable()->unique();
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('centre_site_credentials'); }
};
