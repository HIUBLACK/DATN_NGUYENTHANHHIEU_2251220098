<?php

namespace App\Support;

use Illuminate\Support\Collection;
use stdClass;

/** Danh sách lựa chọn cố định; không truy vấn hoặc ghi bảng danh mục. */
class JobCatalog
{
    public static function all(string $group): Collection
    {
        return collect(config('job-catalog.'.$group, []))
            ->map(function ($value, $id) use ($group) {
                $item = (object) (is_array($value) ? $value : ['name' => $value]);
                $item->id = (int) $id;
                if ($group === 'specializations') {
                    $item->category = self::find('categories', $item->job_category_id);
                }

                return $item;
            })->sortBy('name')->values();
    }

    public static function find(string $group, int|string|null $id): ?stdClass
    {
        return self::all($group)->firstWhere('id', (int) $id);
    }

    public static function matchingSkills(array $names): Collection
    {
        return self::all('skills')->filter(function ($skill) use ($names) {
            return in_array(mb_strtolower(trim($skill->name)), $names, true);
        });
    }

    /** Nhận diện tên kỹ năng trong claim đã qua kiểm tra bằng chứng, không so cả câu với tên. */
    public static function skillsInVerifiedClaims(array $claims, bool $aliases = false): Collection
    {
        return self::all('skills')->filter(function ($skill) use ($claims, $aliases) {
            $names = [$skill->name];
            if ($aliases) {
                $names = array_merge($names, config('job-skill-aliases', [])[$skill->name] ?? []);
            }
            $name = '(?:'.implode('|', array_map(fn ($name) => preg_quote($name, '~'), $names)).')';
            $name = str_replace(' ', '\\s+', $name);
            // Biên Unicode tránh nhận Git từ GitHub, Java từ JavaScript hoặc C từ CSS.
            $pattern = '~(?<![\p{L}\p{N}_+#.])'.$name.'(?![\p{L}\p{N}_+#]|\.[\p{L}\p{N}])~iu';
            foreach ($claims as $claim) {
                if (preg_match($pattern, $claim['text'])) {
                    return true;
                }
            }

            return false;
        });
    }
}
