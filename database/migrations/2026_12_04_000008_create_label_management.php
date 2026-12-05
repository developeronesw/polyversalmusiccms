<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('artist_cases',function(Blueprint $t){
            $t->id();$t->foreignId('artist_id')->unique()->constrained()->restrictOnDelete();$t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('kind',12);$t->string('status',20);$t->string('invite_hash',64)->nullable()->unique();$t->timestampTz('expires_at')->nullable();$t->timestampTz('claimed_at')->nullable();$t->timestampTz('approved_at')->nullable();$t->timestamps();
        });
        Schema::create('legal_documents',function(Blueprint $t){
            $t->id();$t->foreignId('case_id')->constrained('artist_cases')->restrictOnDelete();$t->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();$t->string('kind',24);$t->string('vault_id',32)->unique();$t->string('sha256',64);$t->string('mime',40);$t->unsignedInteger('bytes');$t->timestamps();
        });
        Schema::create('contract_acceptances',function(Blueprint $t){
            $t->id();$t->foreignId('case_id')->unique()->constrained('artist_cases')->restrictOnDelete();$t->foreignId('document_id')->constrained('legal_documents')->restrictOnDelete();$t->foreignId('user_id')->constrained()->restrictOnDelete();$t->string('document_hash',64);$t->text('encrypted_receipt');$t->timestampTz('accepted_at');
        });
        Schema::create('royalty_entries',function(Blueprint $t){
            $t->id();$t->foreignId('artist_id')->constrained()->restrictOnDelete();$t->string('source',180)->unique();$t->string('kind',32);$t->bigInteger('gross_cents');$t->unsignedSmallInteger('rate_bps');$t->bigInteger('amount_cents');$t->foreignId('recorded_by')->constrained('users')->restrictOnDelete();$t->timestamps();
        });
        Schema::create('label_payouts',function(Blueprint $t){
            $t->uuid('id')->primary();$t->foreignId('artist_id')->constrained()->restrictOnDelete();$t->foreignId('created_by')->constrained('users')->restrictOnDelete();$t->unsignedInteger('amount_cents');$t->string('status',24);$t->timestamps();
        });
        Schema::create('play_sessions',function(Blueprint $t){
            $t->id();$t->string('token_hash',64)->unique();$t->string('viewer_hash',64);$t->foreignId('track_id')->constrained()->restrictOnDelete();$t->foreignId('artist_id')->constrained()->restrictOnDelete();$t->string('mode',12);$t->unsignedInteger('duration_ms');$t->unsignedInteger('listened_ms')->default(0);$t->unsignedInteger('sequence')->default(0);$t->timestampTz('last_seen');$t->timestampTz('expires_at');$t->timestampTz('qualified_at')->nullable();$t->timestampTz('completed_at')->nullable();$t->timestamps();$t->index(['artist_id','created_at']);
        });
    }
    public function down():void {foreach(['play_sessions','label_payouts','royalty_entries','contract_acceptances','legal_documents','artist_cases'] as $t)Schema::dropIfExists($t);}
};
