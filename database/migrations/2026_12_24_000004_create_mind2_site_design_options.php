<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('mind2_site_design_options',function(Blueprint $t){
   $t->foreignId('centre_site_id')->primary()->constrained('centre_sites')->cascadeOnDelete();
   $t->unsignedInteger('version')->default(1);$t->json('options');$t->timestamps();
  });
 }
 public function down():void {Schema::dropIfExists('mind2_site_design_options');}
};
