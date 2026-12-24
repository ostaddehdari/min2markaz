<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('mind2_documents',function(Blueprint $t){
   $t->id();$t->foreignId('centre_site_id')->constrained('centre_sites')->restrictOnDelete();
   $t->string('kind',12);$t->string('slug',80);$t->string('title',140);$t->unsignedInteger('version')->default(1);
   $t->json('draft');$t->unsignedBigInteger('published_revision_id')->nullable();$t->timestamp('archived_at')->nullable();$t->timestamps();
   $t->unique(['centre_site_id','kind','slug']);
  });
  Schema::create('mind2_document_revisions',function(Blueprint $t){
   $t->id();$t->foreignId('mind2_document_id')->constrained('mind2_documents')->restrictOnDelete();
   $t->unsignedInteger('version');$t->string('title',140);$t->json('document');$t->timestamps();$t->unique(['mind2_document_id','version']);
  });
  Schema::create('mind2_media',function(Blueprint $t){
   $t->uuid('id')->primary();$t->foreignId('centre_site_id')->constrained('centre_sites')->restrictOnDelete();
   $t->string('path');$t->string('mime',80);$t->unsignedInteger('size');$t->timestamps();
  });
 }
 public function down():void {
  Schema::dropIfExists('mind2_media');Schema::dropIfExists('mind2_document_revisions');Schema::dropIfExists('mind2_documents');
 }
};
