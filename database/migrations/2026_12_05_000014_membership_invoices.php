<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::table('commerce_orders',function(Blueprint $t){$t->string('subscription_id',255)->nullable()->unique();});
  Schema::create('membership_invoices',function(Blueprint $t){
   $t->string('id',255)->primary();$t->foreignUuid('order_id')->constrained('commerce_orders')->restrictOnDelete();
   $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
   $t->string('subscription_id',255)->index();$t->string('status',24);
   $t->string('billing_reason',32);$t->unsignedBigInteger('amount_due');$t->unsignedBigInteger('amount_paid');
   $t->unsignedBigInteger('amount_remaining');$t->unsignedInteger('attempt_count');
   $t->timestampTz('issued_at');$t->timestampTz('paid_at')->nullable();$t->timestamps();
   $t->index(['user_id','issued_at']);
  });
 }
 public function down():void{Schema::dropIfExists('membership_invoices');Schema::table('commerce_orders',function(Blueprint $t){$t->dropUnique(['subscription_id']);$t->dropColumn('subscription_id');});}
};
