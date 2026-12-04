<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
class User extends Authenticatable
{
    use Notifiable;
    protected $fillable = ['name','username','email','password'];
    protected $hidden = ['password','remember_token','mfa_secret','mfa_recovery_hashes','mfa_last_step','mfa_version'];
    protected function casts(): array { return ['email_verified_at'=>'datetime','password'=>'hashed','mfa_secret'=>'encrypted','mfa_recovery_hashes'=>'array','mfa_last_step'=>'integer','mfa_version'=>'integer']; }
}
