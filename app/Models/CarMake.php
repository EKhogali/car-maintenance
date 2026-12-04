<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** الشركات المصنعة للسيارات (قائمة منسدلة قابلة للبحث والتعديل من البيانات الأساسية) */
class CarMake extends Model
{
    protected $fillable = ['name', 'name_en', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    /** [الاسم المخزَّن => النص المعروض] للقوائم المنسدلة: الاسم العربي والإنجليزي معا ليسهل البحث بأيهما */
    public static function options(): array
    {
        return static::query()->where('is_active', true)->orderBy('name')->get()
            ->mapWithKeys(fn(self $m) => [$m->name => $m->name_en ? "{$m->name} — {$m->name_en}" : $m->name])
            ->all();
    }
}
