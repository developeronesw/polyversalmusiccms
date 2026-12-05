<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('videos',function(Blueprint $t){
            $t->id();$t->foreignId('artist_id')->constrained()->restrictOnDelete();
            $t->string('title',180);$t->string('youtube_id',11);
            $t->text('description')->nullable();$t->string('status',16)->default('draft');
            $t->boolean('featured')->default(false);$t->timestamps();
            $t->unique(['artist_id','youtube_id']);
        });
    }
    public function down(): void {Schema::dropIfExists('videos');}
};
