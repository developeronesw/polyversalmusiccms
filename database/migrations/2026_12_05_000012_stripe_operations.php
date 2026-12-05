<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('stripe_operations',function(Blueprint $t){
   $t->uuid('id')->primary();$t->foreignUuid('order_id')->constrained('commerce_orders')->restrictOnDelete();
   $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();$t->string('kind',24);$t->unsignedInteger('amount_cents');
   $t->string('status',24);$t->string('provider_id',255)->nullable()->unique();$t->timestamps();
   $t->index(['order_id','status']);
  });
 }
 public function down():void{Schema::dropIfExists('stripe_operations');}
};
