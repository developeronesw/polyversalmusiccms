<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('username')->unique(); $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable(); $table->string('password');
            $table->string('role',32)->default('listener'); $table->rememberToken(); $table->timestamps();
        });
        Schema::create('settings', function (Blueprint $table) {
            $table->id(); $table->string('key')->unique(); $table->json('value'); $table->timestamps();
        });
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id(); $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event',100); $table->json('details')->nullable(); $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('password_reset_tokens',function(Blueprint $table){$table->string('email')->primary();$table->string('token');$table->timestamp('created_at')->nullable();});
    }
    public function down(): void { Schema::dropIfExists('password_reset_tokens'); Schema::dropIfExists('audit_events'); Schema::dropIfExists('settings'); Schema::dropIfExists('users'); }
};
