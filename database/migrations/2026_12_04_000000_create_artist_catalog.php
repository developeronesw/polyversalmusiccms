<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('artists',function(Blueprint $t){
            $t->id(); $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name',120); $t->string('slug',140)->unique();
            $t->string('kind',16)->default('human'); $t->string('genre',100)->nullable();
            $t->text('bio')->nullable(); $t->boolean('active')->default(true);
            $t->boolean('published')->default(false); $t->timestamps();
        });
        Schema::create('media_assets',function(Blueprint $t){
            $t->id(); $t->foreignId('artist_id')->constrained()->restrictOnDelete();
            $t->string('object_id',32); $t->string('kind',24); $t->string('mime',100);
            $t->string('filename',255); $t->unsignedBigInteger('bytes'); $t->timestamps();
            $t->unique(['artist_id','object_id']);
        });
        Schema::table('artists',fn(Blueprint $t)=>$t->foreignId('artwork_id')->nullable()->constrained('media_assets')->nullOnDelete());
        Schema::create('releases',function(Blueprint $t){
            $t->id(); $t->foreignId('artist_id')->constrained()->restrictOnDelete();
            $t->foreignId('artwork_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $t->string('title',180); $t->string('slug',190); $t->string('kind',16);
            $t->text('description')->nullable(); $t->date('release_date')->nullable();
            $t->string('status',24)->default('draft'); $t->timestamps();
            $t->unique(['artist_id','slug']);
        });
    }
    public function down(): void {
        Schema::dropIfExists('releases');
        Schema::table('artists',fn(Blueprint $t)=>$t->dropConstrainedForeignId('artwork_id'));
        Schema::dropIfExists('media_assets'); Schema::dropIfExists('artists');
    }
};
