<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('tracks',function(Blueprint $t){
            $t->id(); $t->foreignId('release_id')->constrained()->restrictOnDelete();
            $t->foreignId('master_id')->constrained('media_assets')->restrictOnDelete();
            $t->foreignId('preview_id')->nullable()->constrained('media_assets')->restrictOnDelete();
            $t->string('title',180); $t->unsignedSmallInteger('position');
            $t->unsignedInteger('duration_ms')->nullable();
            $t->unsignedInteger('preview_duration_ms')->nullable();
            $t->json('metadata')->nullable(); $t->string('status',20)->default('queued');
            $t->timestamps(); $t->unique(['release_id','position']);
        });
    }
    public function down(): void { Schema::dropIfExists('tracks'); }
};
