<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('website_media',function(Blueprint $t){
            $t->id();$t->string('filename',250);$t->string('mime',32);$t->longText('data');$t->timestamp('created_at');
        });
    }
    public function down(): void {Schema::dropIfExists('website_media');}
};
