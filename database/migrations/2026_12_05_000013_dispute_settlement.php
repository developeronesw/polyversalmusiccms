<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{
  Schema::create('stripe_dispute_actions',function(Blueprint $t){
   $t->string('dispute_id',255)->primary();$t->uuid('id')->unique();
   $t->foreignUuid('order_id')->constrained('commerce_orders')->restrictOnDelete();
   $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
   $t->string('action',16);$t->string('payload_hash',64);$t->string('status',24);$t->timestamps();
  });
  Schema::create('wallet_disputes',function(Blueprint $t){
   $t->string('dispute_id',255)->primary();$t->foreignUuid('order_id')->constrained('commerce_orders')->restrictOnDelete();
   $t->unsignedInteger('amount_cents');$t->string('outcome',24);$t->unsignedInteger('debited_cents');
   $t->foreignId('recorded_by')->constrained('users')->restrictOnDelete();$t->timestampTz('created_at');
  });
 }
 public function down():void{Schema::dropIfExists('wallet_disputes');Schema::dropIfExists('stripe_dispute_actions');}
};
