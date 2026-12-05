<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::table('tracks',function(Blueprint $t){$t->boolean('is_beat')->default(false);$t->text('license_terms')->nullable();});
        Schema::table('music_purchases',function(Blueprint $t){$t->text('license_terms')->nullable();});
    }
    public function down():void{
        Schema::table('music_purchases',fn(Blueprint $t)=>$t->dropColumn('license_terms'));
        Schema::table('tracks',fn(Blueprint $t)=>$t->dropColumn(['is_beat','license_terms']));
    }
};
