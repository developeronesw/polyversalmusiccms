<?php
namespace App\Services;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
final class CatalogAccess
{
    public static function artists(User $user,bool $label): Builder
    {
        if ($label) {
            abort_unless($user->hasAnyRole(['owner','administrator']),403);
            return DB::table('artists');
        }
        abort_unless($user->hasAnyRole(['owner','artist','producer']),403);
        // The owner can assign their own profile; label-wide management stays in /admin.
        return DB::table('artists')->where('user_id',$user->id)->where('active',true);
    }
    public static function artist(User $user,bool $label,int $id): object
    {
        $artist=self::artists($user,$label)->where('id',$id)->first();
        abort_unless($artist,404);
        return $artist;
    }
}
