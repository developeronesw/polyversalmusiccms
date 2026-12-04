<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Setting extends Model
{
    protected $fillable = ['key','value'];
    protected function casts(): array { return ['value'=>'array']; }
    public static function read(string $key, mixed $default = null): mixed { return static::where('key',$key)->first()?->value ?? $default; }
    public static function put(string $key, array $value): void { static::updateOrCreate(['key'=>$key],['value'=>$value]); }
}
