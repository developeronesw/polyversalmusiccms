<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('payment_reviews',function(Blueprint $t){
            $t->id();$t->string('event_id',255)->unique();$t->string('event_type',80);
            $t->string('provider_object_id',255);$t->string('payment_intent',255)->nullable()->index();
            $t->foreignUuid('order_id')->nullable()->constrained('commerce_orders')->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('order_kind',24)->nullable();
            $t->timestampTz('created_at');
        });
    }
    public function down():void{Schema::dropIfExists('payment_reviews');}
};
