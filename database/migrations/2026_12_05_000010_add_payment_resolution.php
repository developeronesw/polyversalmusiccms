<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::table('payment_reviews',function(Blueprint $t){
            $t->timestampTz('resolved_at')->nullable();
            $t->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('resolution',40)->nullable();
        });
        Schema::create('wallet_refunds',function(Blueprint $t){
            $t->string('refund_id',255)->primary();
            $t->foreignUuid('order_id')->constrained('commerce_orders')->restrictOnDelete();
            $t->unsignedInteger('amount_cents');
            $t->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $t->timestampTz('created_at');
        });
    }
    public function down():void {
        Schema::dropIfExists('wallet_refunds');
        Schema::table('payment_reviews',function(Blueprint $t){$t->dropConstrainedForeignId('resolved_by');$t->dropColumn(['resolved_at','resolution']);});
    }
};
