<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class UserRolesController
{
    public function index()
    {
        $users=User::query()->orderBy('id')->paginate(30)->through(fn(User $u)=>[
            'id'=>$u->id,'name'=>$u->name,'email'=>$u->email,'role'=>$u->role,'roles'=>$u->roleNames(),'verified'=>$u->hasVerifiedEmail(),
        ]);
        return Inertia::render('Users',['users'=>$users,'assignable'=>User::ASSIGNABLE_ROLES]);
    }
    public function update(Request $request,User $user)
    {
        abort_if($user->role==='owner' || $user->id===$request->user()->id,403);
        $v=$request->validate([
            'primary'=>'required|'.Rule::in(User::ASSIGNABLE_ROLES),
            'roles'=>'present|array|max:5',
            'roles.*'=>['string','distinct',Rule::in(User::ASSIGNABLE_ROLES)],
        ]);
        DB::transaction(function()use($user,$v,$request){
            $target=User::query()->lockForUpdate()->findOrFail($user->id);
            abort_if($target->role==='owner',403);
            $before=$target->roleNames();
            $target->role=$v['primary'];
            $extra=array_values(array_diff($v['roles'],[$target->role]));
            DB::table('user_role_grants')->where('user_id',$target->id)->delete();
            foreach($extra as $role) DB::table('user_role_grants')->insert(['user_id'=>$target->id,'role'=>$role]);
            $target->mfa_version=($target->mfa_version??0)+1;
            $target->setRememberToken(Str::random(60));
            $target->save();
            DB::table('audit_events')->insert(['user_id'=>$request->user()->id,'event'=>'user.roles_updated','details'=>json_encode(['target'=>$target->id,'before'=>$before,'after'=>$target->roleNames()],JSON_THROW_ON_ERROR),'created_at'=>now()]);
        });
        return back()->with('status','Account roles updated. Protected access now requires a fresh authenticator challenge.');
    }
}
