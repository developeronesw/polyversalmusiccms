<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {Schema::table('tracks',fn(Blueprint $t)=>$t->json('waveform')->nullable());}
    public function down(): void {Schema::table('tracks',fn(Blueprint $t)=>$t->dropColumn('waveform'));}
};
