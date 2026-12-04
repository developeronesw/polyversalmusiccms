<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('custom_pages',function(Blueprint $t){
            $t->id();$t->string('slug',120)->unique();$t->string('title',160);
            $t->json('blocks');$t->boolean('published')->default(false);$t->timestamps();
        });
    }
    public function down(): void {Schema::dropIfExists('custom_pages');}
};
