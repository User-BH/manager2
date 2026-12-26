<?php

namespace Database\Factories;

use App\Models\Complex;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Unit>
 */
class UnitFactory extends Factory
{
    protected $model = Unit::class;

    public const COMMERCIAL = ['corners_count' => '1', 'position' => 'main_corridor', 'business_name' => 'فروشگاه نمونه', 'business_type' => 'clothing'];

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // اگر مجتمعی داده نشود، یکی ساخته می‌شود؛ `complex_id` اجباری است
            'complex_id' => Complex::factory(),
            'unit_number' => (string) fake()->unique()->numberBetween(1, 9999),
            'floor' => fake()->numberBetween(1, 10),
            'area' => fake()->numberBetween(60, 160),
            // اطلاعاتِ لازمِ واحد (۱۴/۱، د-۵): واحدِ نمونه کامل است؛ آزمونِ قفل آن را صریحاً خالی می‌کند
            'unit_type' => 'residential',
            'rooms_count' => 3,
            'bedrooms_count' => 2,
            'bathrooms_count' => 1,
            'block' => '1',
            'residents_count' => 2,
            // لازم‌های واحدِ تجاری (۱۶/۵)؛ برای مسکونی خوانده نمی‌شوند
            'details' => self::COMMERCIAL,
        ];
    }
}
