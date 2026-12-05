<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::table('tracks',function(Blueprint $t){
            $t->foreignId('stream_id')->nullable()->constrained('media_assets')->restrictOnDelete();
            $t->unsignedInteger('download_cents')->nullable();
        });
        Schema::table('releases',function(Blueprint $t){$t->unsignedInteger('download_cents')->nullable();$t->boolean('stream_pass')->default(true);});
        Schema::create('wallets',function(Blueprint $t){$t->foreignId('user_id')->primary()->constrained()->restrictOnDelete();$t->bigInteger('balance_cents')->default(0);$t->timestamps();});
        Schema::create('wallet_entries',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->restrictOnDelete();$t->bigInteger('amount_cents');$t->string('reference',180)->unique();$t->string('kind',32);$t->foreignId('artist_id')->nullable()->constrained()->restrictOnDelete();$t->timestamps();});
        Schema::create('stream_grants',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->restrictOnDelete();$t->string('scope',12);$t->unsignedBigInteger('target_id');$t->timestampTz('expires_at');$t->unique(['user_id','scope','target_id']);});
        Schema::create('music_purchases',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->restrictOnDelete();$t->foreignId('track_id')->constrained()->restrictOnDelete();$t->string('reference',180);$t->timestamps();$t->unique(['user_id','track_id']);});
        Schema::create('commerce_orders',function(Blueprint $t){$t->uuid('id')->primary();$t->foreignId('user_id')->constrained()->restrictOnDelete();$t->string('kind',24);$t->string('status',24)->default('pending');$t->unsignedInteger('subtotal_cents');$t->unsignedInteger('total_cents')->nullable();$t->json('items');$t->string('stripe_session',255)->nullable()->unique();$t->string('payment_intent',255)->nullable()->unique();$t->json('shipping')->nullable();$t->timestamps();});
        Schema::create('stream_memberships',function(Blueprint $t){$t->foreignId('user_id')->primary()->constrained()->restrictOnDelete();$t->string('subscription_id',255)->unique();$t->string('customer_id',255);$t->string('status',24);$t->timestampTz('expires_at');$t->timestamps();});
        Schema::create('merch_products',function(Blueprint $t){$t->id();$t->foreignId('artist_id')->constrained()->restrictOnDelete();$t->string('title',180);$t->text('description')->nullable();$t->unsignedInteger('price_cents');$t->unsignedInteger('shipping_cents');$t->foreignId('artwork_id')->nullable()->constrained('media_assets')->restrictOnDelete();$t->json('gallery');$t->boolean('published')->default(false);$t->timestamps();});
        Schema::create('merch_variants',function(Blueprint $t){$t->id();$t->foreignId('product_id')->constrained('merch_products')->restrictOnDelete();$t->string('size',32);$t->unsignedInteger('stock');$t->boolean('active')->default(true);$t->unique(['product_id','size']);});
        Schema::create('cart_items',function(Blueprint $t){$t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();$t->foreignId('variant_id')->constrained('merch_variants')->restrictOnDelete();$t->unsignedInteger('quantity');$t->unique(['user_id','variant_id']);});
    }
    public function down():void {
        foreach(['cart_items','merch_variants','merch_products','stream_memberships','commerce_orders','music_purchases','stream_grants','wallet_entries','wallets'] as $table)Schema::dropIfExists($table);
        Schema::table('tracks',function(Blueprint $t){$t->dropConstrainedForeignId('stream_id');$t->dropColumn('download_cents');});
        Schema::table('releases',fn(Blueprint $t)=>$t->dropColumn(['download_cents','stream_pass']));
    }
};
