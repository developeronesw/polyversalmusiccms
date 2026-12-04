<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
class User extends Authenticatable implements \Illuminate\Contracts\Auth\MustVerifyEmail
{
    use Notifiable;
    protected $fillable = ['name','username','email','password'];
    protected $hidden = ['password','remember_token','mfa_secret','mfa_recovery_hashes','mfa_last_step','mfa_version'];
    public const ASSIGNABLE_ROLES=['listener','artist','producer','moderator','administrator'];
    public const PRIVILEGED_ROLES=['owner','administrator','moderator','artist','producer'];
    public function roleNames(): array
    {
        $extra=\Illuminate\Support\Facades\DB::table('user_role_grants')->where('user_id',$this->id)->pluck('role')->filter(fn($r)=>in_array($r,self::ASSIGNABLE_ROLES,true))->all();
        return array_values(array_unique(array_merge([$this->role],$extra)));
    }
    public function hasRole(string $role): bool { return in_array($role,$this->roleNames(),true); }
    public function hasAnyRole(array $roles): bool { return (bool)array_intersect($roles,$this->roleNames()); }
    protected function casts(): array { return ['email_verified_at'=>'datetime','password'=>'hashed','mfa_secret'=>'encrypted','mfa_recovery_hashes'=>'array','mfa_last_step'=>'integer','mfa_version'=>'integer']; }
}
