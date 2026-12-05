<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
    public function up():void{
        Schema::create('company_royalty_pools',function(Blueprint $t){
            $t->id();$t->date('month')->unique();$t->unsignedInteger('budget_cents');$t->foreignId('recorded_by')->constrained('users')->restrictOnDelete();$t->timestamps();
        });
        Schema::table('label_payouts',function(Blueprint $t){
            $t->string('payment_reference',120)->nullable()->unique();$t->foreignId('settled_by')->nullable()->constrained('users')->restrictOnDelete();$t->timestampTz('settled_at')->nullable();
        });
    }
    public function down():void{
        Schema::table('label_payouts',function(Blueprint $t){$t->dropUnique(['payment_reference']);$t->dropConstrainedForeignId('settled_by');$t->dropColumn(['payment_reference','settled_at']);});
        Schema::dropIfExists('company_royalty_pools');
    }
};
