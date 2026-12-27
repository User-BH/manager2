<?php

namespace App\Support\Information;

use App\Enums\ComplexType;
use Illuminate\Validation\Rule;

/**
 * تعریفِ چهار فرمِ «اطلاعات مجتمع» و «اطلاعات واحد» — مسکونی و تجاری جدا (مرحلهٔ ۱۶ · فاز ۵؛ سندها: «محتویاتِ این آیتم باید
 * با محتویاتِ آیتم در مجتمعِ تجاری فرق داشته باشد»).
 *
 * یک سرچشمه برای همه: قواعدِ سرور (`rules`)، فهرستِ «مانده» ِ قفل (`CompletionPolicy`)، و فرمِ رابط که از همین فهرست Zod
 * می‌سازد — پس «لازم» در رابط و سرور هرگز دو چیز نمی‌شود. هر فیلد یا ستونِ خودش را دارد (`COMPLEX_COLUMNS`، `UNIT_COLUMNS`)
 * یا در `details` ِ JSON می‌نشیند؛ نامش در هر دو حال همان کلید است.
 *
 * @phpstan-type Field array{name: string, label: string, kind: string, required: bool, group: string, options?: array<string, string>, min?: int|float, max?: int|float, pattern?: string, patternMessage?: string, chars?: string, hint?: string, showWhen?: array{field: string, value: string}}
 */
final class InformationForms
{
    /** ستون‌های خودِ جدولِ `complexes`؛ بقیه در `details` */
    public const COMPLEX_COLUMNS = [
        'name', 'brand_name', 'address', 'province', 'city', 'postal_code', 'latitude', 'longitude', 'description',
        'common_areas', 'facilities', 'facilities_other', 'phone', 'board', 'response_hours', 'emergency_info',
    ];

    /** ستون‌های خودِ جدولِ `units`؛ بقیه در `details` */
    public const UNIT_COLUMNS = [
        'floor', 'area', 'residents_count', 'parking_count', 'storage_count', 'block', 'rooms_count', 'bedrooms_count',
        'bathrooms_count', 'parking_numbers', 'storage_numbers', 'orientation', 'description',
    ];

    /** مالِ شخصِ ساکن، نه خودِ واحد: با رفتنِ او پاک می‌شود (سندِ مدیر: «جای اسم و موبایل و نوع کسب و کار … حذف شود») */
    public const PERSON_FIELDS = ['residents_count', 'business_name', 'business_type', 'business_hours', 'employees_count', 'plates', 'has_car', 'cars_count', 'pets'];

    /**
     * با «جزئیات ۱» و «جزئیات ۲» از اختیاری به الزامی آمدند. مجتمع یا واحدی که فرمش را پیش از آن کامل کرده بی‌خبر قفل نمی‌شود
     * (`CompletionPolicy`)؛ فرم در ذخیره‌ی بعدی می‌پرسدش.
     */
    public const REQUIRED_LATER = ['blocks_count', 'block', 'residents_count'];

    /** نویسه‌هایی که رابط اجازه‌ی تایپشان را می‌دهد — کلاسِ regex ِ مشترکِ PHP و JavaScript */
    private const DIGITS = '0-9۰-۹٠-٩';

    private const LETTERS = "\\p{L}\\p{M}\\s\u{200C}";

    public const PROVINCES = [
        'آذربایجان شرقی', 'آذربایجان غربی', 'اردبیل', 'اصفهان', 'البرز', 'ایلام', 'بوشهر', 'تهران', 'چهارمحال و بختیاری',
        'خراسان جنوبی', 'خراسان رضوی', 'خراسان شمالی', 'خوزستان', 'زنجان', 'سمنان', 'سیستان و بلوچستان', 'فارس', 'قزوین', 'قم',
        'کردستان', 'کرمان', 'کرمانشاه', 'کهگیلویه و بویراحمد', 'گلستان', 'گیلان', 'لرستان', 'مازندران', 'مرکزی', 'هرمزگان',
        'همدان', 'یزد',
    ];

    public const ORIENTATIONS = [
        'north' => 'شمالی', 'south' => 'جنوبی', 'east' => 'شرقی', 'west' => 'غربی',
        'northeast' => 'شمال‌شرقی', 'northwest' => 'شمال‌غربی', 'southeast' => 'جنوب‌شرقی', 'southwest' => 'جنوب‌غربی',
    ];

    /**
     * امکانات و تأسیسات: دستگاه، شبکه و خدمتی که مجتمع دارد. فضایی که ساکنان با هم در آن شریک‌اند «مشاعات» است و این‌جا نمی‌آید؛
     * هیچ کلیدی در هر دو فهرست نیست («جزئیات ۲»، بندِ ۲).
     */
    private const RESIDENTIAL_FACILITIES = [
        'elevator' => 'آسانسور', 'boiler_room' => 'موتورخانه مرکزی', 'meter_room' => 'اتاق کنتور و تأسیسات', 'emergency_power' => 'برق اضطراری', 'fire_system' => 'اعلام و اطفای حریق',
        'water_pump' => 'پمپ و مخزن آب', 'water_treatment' => 'تصفیه آب', 'guard' => 'نگهبانی', 'janitor' => 'سرایداری', 'cctv' => 'دوربین مداربسته',
        'access_control' => 'کنترل ورود', 'parking_gate' => 'در برقی پارکینگ', 'video_intercom' => 'آیفون تصویری', 'central_antenna' => 'آنتن مرکزی',
        'internet' => 'اینترنت مرکزی', 'waste_chute' => 'شوتینگ زباله', 'ev_charger' => 'شارژر خودروی برقی', 'solar_panel' => 'پنل خورشیدی',
        'wheelchair_access' => 'رمپ و دسترسی ویلچر', 'other' => 'سایر',
    ];

    private const COMMERCIAL_FACILITIES = [
        'elevator' => 'آسانسور', 'freight_elevator' => 'آسانسور باربری', 'escalator' => 'پله برقی', 'boiler_room' => 'موتورخانه مرکزی', 'meter_room' => 'اتاق کنتور و تأسیسات',
        'central_hvac' => 'تهویه مطبوع مرکزی', 'emergency_power' => 'برق اضطراری', 'fire_system' => 'اعلام و اطفای حریق', 'water_pump' => 'پمپ و مخزن آب',
        'guard' => 'نگهبانی', 'cleaning' => 'خدمات نظافت', 'cctv' => 'دوربین مداربسته', 'access_control' => 'کنترل ورود', 'parking_gate' => 'در برقی پارکینگ',
        'public_wifi' => 'اینترنت عمومی', 'paging' => 'سیستم صوتی و پیج', 'atm' => 'خودپرداز', 'billboards' => 'تابلوی تبلیغاتی', 'ev_charger' => 'شارژر خودروی برقی',
        'solar_panel' => 'پنل خورشیدی', 'wheelchair_access' => 'رمپ و دسترسی ویلچر', 'other' => 'سایر',
    ];

    private const RESIDENTIAL_COMMONS = [
        'stairs' => 'راهرو و راه‌پله', 'landing' => 'پاگرد', 'entrance' => 'ورودی و لابی', 'roof' => 'پشت‌بام', 'yard' => 'حیاط و محوطه', 'green_space' => 'فضای سبز',
        'parking_area' => 'پارکینگ مشترک و رمپ', 'guest_parking' => 'پارکینگ مهمان', 'shared_storage' => 'انباری مشترک', 'janitor_room' => 'اتاق سرایداری یا نگهبانی',
        'hall' => 'سالن اجتماعات', 'gym' => 'باشگاه', 'pool' => 'استخر', 'sauna' => 'سونا و جکوزی', 'playground' => 'زمین بازی کودکان', 'roof_garden' => 'روف‌گاردن',
        'barbecue' => 'محل باربیکیو', 'car_wash' => 'کارواش', 'laundry' => 'اتاق لباس‌شویی', 'shared_restroom' => 'سرویس بهداشتی مشترک', 'waste_room' => 'اتاق زباله',
        'light_well' => 'نورگیر و پاسیو', 'facade' => 'نمای ساختمان', 'other' => 'سایر',
    ];

    private const COMMERCIAL_COMMONS = [
        'corridors' => 'راهروها', 'stairs' => 'راه‌پله', 'entrance' => 'ورودی و لابی', 'atrium' => 'فضای میانی و آتریوم', 'roof' => 'پشت‌بام', 'yard' => 'محوطه‌ی بیرونی',
        'green_space' => 'فضای سبز', 'parking_area' => 'پارکینگ مشترک و رمپ', 'customer_parking' => 'پارکینگ مشتریان', 'loading_dock' => 'محل تخلیه و بارگیری',
        'shared_storage' => 'انبار مشترک', 'food_court' => 'فودکورت', 'prayer_room' => 'نمازخانه', 'public_restroom' => 'سرویس بهداشتی عمومی', 'hall' => 'سالن همایش',
        'kids_area' => 'فضای بازی کودکان', 'information_desk' => 'میز اطلاعات', 'guard_room' => 'اتاق نگهبانی', 'waste_room' => 'اتاق زباله',
        'facade' => 'نمای ساختمان و محل تابلوها', 'other' => 'سایر',
    ];

    private const HEATING = ['package' => 'پکیج', 'central' => 'موتورخانه مرکزی', 'heater' => 'بخاری', 'floor' => 'گرمایش از کف', 'fan_coil' => 'فن‌کویل', 'other' => 'سایر'];

    private const COOLING = ['evaporative' => 'کولر آبی', 'split' => 'کولر گازی', 'central' => 'چیلر مرکزی', 'fan_coil' => 'فن‌کویل', 'none' => 'ندارد', 'other' => 'سایر'];

    private const FLOORING = ['ceramic' => 'سرامیک', 'parquet' => 'پارکت', 'stone' => 'سنگ', 'carpet' => 'موکت', 'epoxy' => 'اپوکسی', 'other' => 'سایر'];

    public const BUSINESS_TYPES = [
        'clothing' => 'پوشاک', 'shoes_bags' => 'کیف و کفش', 'jewelry' => 'طلا و جواهر', 'cosmetics' => 'آرایشی و بهداشتی',
        'electronics' => 'موبایل و دیجیتال', 'home_appliances' => 'لوازم خانگی', 'food' => 'مواد غذایی', 'restaurant' => 'رستوران و کافه',
        'pharmacy' => 'داروخانه', 'medical' => 'مطب و کلینیک', 'office' => 'دفتر کار', 'services' => 'خدمات', 'education' => 'آموزشی',
        'entertainment' => 'تفریحی و ورزشی', 'bank' => 'بانک و بیمه', 'warehouse' => 'انبار', 'other' => 'سایر',
    ];

    /** @return list<Field> */
    public static function complex(ComplexType $type): array
    {
        $commercial = $type === ComplexType::Commercial;
        $provinces = array_combine(self::PROVINCES, self::PROVINCES);

        return [
            self::text('name', 'نام مجتمع', true, 'هویت و آدرس', max: 150),
            self::select('building_type', 'نوع ساختمان', true, 'هویت و آدرس', $commercial
                ? ['mall' => 'مرکز خرید', 'passage' => 'پاساژ', 'office_tower' => 'برج اداری-تجاری', 'bazaar' => 'بازارچه', 'medical' => 'ساختمان پزشکان', 'warehouse' => 'مجموعه انبار و کارگاه', 'other' => 'سایر']
                : ['apartment' => 'آپارتمان', 'tower' => 'برج', 'townhouse' => 'شهرک یا مجموعه چند بلوک', 'villa' => 'مجموعه ویلایی', 'other' => 'سایر']),
            self::select('province', 'استان', true, 'هویت و آدرس', $provinces),
            self::text('city', 'شهر', true, 'هویت و آدرس', max: 60, pattern: '^['.self::LETTERS.'\\-]+$', patternMessage: 'نام شهر فقط با حروف نوشته شود.', chars: self::LETTERS.'\\-'),
            self::textarea('address', 'آدرس کامل', true, 'هویت و آدرس', max: 255),
            self::integer('floors_count', 'تعداد طبقات', true, 'ساختار', 1, 200),
            self::integer('blocks_count', 'تعداد بلوک', true, 'ساختار', 1, 200, 'اگر یک ساختمان است، ۱ بنویسید'),

            self::integer('basements_count', 'تعداد طبقه‌ی زیرزمین', false, 'ساختار', 0, 20),
            self::integer('build_year', 'سال ساخت (شمسی)', false, 'ساختار', 1300, 1500),
            ...($commercial ? [
                self::integer('entrances_count', 'تعداد ورودی', false, 'ساختار', 1, 100),
                self::decimal('total_area', 'زیربنای کل (متر مربع)', false, 'ساختار', 1, 10_000_000),
                self::text('opening_hours', 'ساعات کاری مجتمع', false, 'ساختار', max: 150, hint: 'مثلاً هر روز ۱۰ تا ۲۲'),
            ] : [
                self::integer('units_per_floor', 'واحد در هر طبقه', false, 'ساختار', 1, 200),
                self::select('facade', 'نمای ساختمان', false, 'ساختار', ['stone' => 'سنگ', 'brick' => 'آجر', 'composite' => 'کامپوزیت', 'cement' => 'سیمان', 'glass' => 'شیشه', 'other' => 'سایر']),
            ]),
            self::pick('facilities', 'امکانات و تأسیسات', $commercial ? self::COMMERCIAL_FACILITIES : self::RESIDENTIAL_FACILITIES, 'امکانات و تأسیسات'),
            self::otherOf('facilities', self::text('facilities_other', 'امکانات دیگر', false, 'امکانات و تأسیسات', max: 255, hint: 'مواردی که در فهرست نیست')),
            self::pick('shared_areas', 'مشاعات', $commercial ? self::COMMERCIAL_COMMONS : self::RESIDENTIAL_COMMONS, 'امکانات و تأسیسات'),
            self::otherOf('shared_areas', self::text('common_areas', 'مشاعات دیگر', false, 'امکانات و تأسیسات', max: 500, hint: 'مواردی که در فهرست نیست')),
            self::select('heating', 'سیستم گرمایش', false, 'امکانات و تأسیسات', self::HEATING),
            self::select('cooling', 'سیستم سرمایش', false, 'امکانات و تأسیسات', self::COOLING),
            self::multi('shared_meters', 'کنتورهای مشترک', ['water' => 'آب', 'electricity' => 'برق', 'gas' => 'گاز'], 'امکانات و تأسیسات'),

            self::text('brand_name', 'نام تجاری', false, 'سایر', max: 150),
            self::postalCode(),
            self::textarea('description', 'توضیحات', false, 'سایر', max: 2000),
        ];
    }

    /**
     * فیلدهای واحد، جز شماره و نسبت (مالک یا مستأجر) که هویتِ ثبت‌اند و جدا سنجیده می‌شوند (`UnitDeclarations`).
     *
     * @return list<Field>
     */
    public static function unit(ComplexType $type): array
    {
        $commercial = $type === ComplexType::Commercial;

        $codes = self::DIGITS.self::LETTERS.'،,\\-/';
        $meter = ['pattern' => '^[0-9A-Za-z\\-/]*$', 'patternMessage' => 'فقط رقم و حرف انگلیسی.', 'chars' => self::DIGITS.'A-Za-z\\-/'];
        $block = self::text('block', 'بلوک', true, 'مشخصات واحد', max: 20, pattern: '^['.self::DIGITS.self::LETTERS.'\\-]+$', patternMessage: 'بلوک را با عدد یا حرف بنویسید.', chars: self::DIGITS.self::LETTERS.'\\-', hint: 'مثلاً ۲ یا الف؛ اگر یک بلوک است، ۱');
        $common = [
            self::integer('parking_count', 'تعداد پارکینگ', false, 'پارکینگ و انباری', 0, 50),
            self::text('parking_numbers', 'شماره پارکینگ', false, 'پارکینگ و انباری', max: 100, pattern: '^['.$codes.']+$', patternMessage: 'فقط عدد، حرف و ویرگول.', chars: $codes),
            self::integer('storage_count', $commercial ? 'تعداد انبار' : 'تعداد انباری', false, 'پارکینگ و انباری', 0, 50),
            self::text('storage_numbers', $commercial ? 'شماره انبار' : 'شماره انباری', false, 'پارکینگ و انباری', max: 100, pattern: '^['.$codes.']+$', patternMessage: 'فقط عدد، حرف و ویرگول.', chars: $codes),
        ];
        $systems = [
            self::select('heating', 'گرمایش', false, 'تأسیسات', self::HEATING),
            self::select('cooling', 'سرمایش', false, 'تأسیسات', self::COOLING),
            self::select('flooring', 'کف‌پوش', false, 'تأسیسات', self::FLOORING),
            self::text('meter_water', 'شماره کنتور آب', false, 'تأسیسات', 30, ...$meter),
            self::text('meter_electricity', 'شماره کنتور برق', false, 'تأسیسات', 30, ...$meter),
            self::text('meter_gas', 'شماره کنتور گاز', false, 'تأسیسات', 30, ...$meter),
        ];

        if ($commercial) {
            return [
                self::integer('floor', 'طبقه', true, 'مشخصات واحد', -20, 200, 'همکف ۰ و زیرزمین منفی است'),
                self::decimal('area', 'متراژ (متر مربع)', true, 'مشخصات واحد', 1, 100_000),
                self::integer('rooms_count', 'تعداد اتاق', true, 'مشخصات واحد', 0, 50, 'اگر ندارد ۰ بنویسید'),
                $block,
                self::select('corners_count', 'چند نبش', true, 'مشخصات واحد', ['1' => 'یک‌نبش', '2' => 'دونبش', '3' => 'سه‌نبش', '4' => 'چهارنبش']),
                self::select('position', 'موقعیت واحد', true, 'مشخصات واحد', ['main_entrance' => 'کنار ورودی اصلی', 'main_corridor' => 'راهروی اصلی', 'side_corridor' => 'راهروی فرعی', 'escalator' => 'کنار پله برقی یا آسانسور', 'street' => 'رو به خیابان', 'dead_end' => 'انتهای راهرو']),
                self::text('business_name', 'نام کسب و کار', true, 'کسب و کار', max: 120),
                self::select('business_type', 'نوع کسب و کار', true, 'کسب و کار', self::BUSINESS_TYPES),
                ...$common,
                self::pick('amenities', 'امکانات واحد', ['showcase' => 'ویترین', 'mezzanine' => 'نیم‌طبقه', 'kitchenette' => 'آبدارخانه', 'restroom' => 'سرویس بهداشتی', 'bath' => 'حمام', 'signboard' => 'محل تابلو', 'security_shutter' => 'کرکره برقی', 'three_phase' => 'برق سه‌فاز', 'phone_line' => 'خط تلفن', 'internet' => 'اینترنت', 'cctv' => 'دوربین', 'alarm' => 'دزدگیر', 'exhaust' => 'هواکش صنعتی', 'balcony' => 'بالکن', 'freight_access' => 'دسترسی باربری', 'other' => 'سایر'], 'امکانات'),
                self::otherOf('amenities', self::text('amenities_other', 'امکانات دیگر', false, 'امکانات', max: 255, hint: 'مواردی که در فهرست نیست')),
                ...$systems,
                self::postalCode(),
                self::textarea('description', 'توضیحات', false, 'سایر', max: 2000),
            ];
        }

        return [
            self::integer('floor', 'طبقه', true, 'مشخصات واحد', -20, 200, 'همکف ۰ و زیرزمین منفی است'),
            self::decimal('area', 'متراژ (متر مربع)', true, 'مشخصات واحد', 1, 100_000),
            self::integer('rooms_count', 'تعداد اتاق', true, 'مشخصات واحد', 0, 50),
            $block,
            // مبنای «تقسیم بر اساس تعداد نفرات» ِ قبض است؛ پس لازم است («جزئیات ۲»، بندِ ۱۴)
            self::integer('residents_count', 'تعداد ساکنان', true, 'مشخصات واحد', 1, 50, 'چند نفر در این واحد زندگی می‌کنند'),
            self::select('has_car', 'خودرو', false, 'ساکنان', ['no' => 'ندارد', 'yes' => 'دارد']),
            [...self::select('cars_count', 'تعداد خودرو', false, 'ساکنان', ['1' => 'یک خودرو', '2' => 'دو خودرو', '3' => 'سه خودرو', '4' => 'چهار خودرو', '5' => 'پنج خودرو یا بیشتر']), 'showWhen' => ['field' => 'has_car', 'value' => 'yes']],
            self::select('pets', 'حیوان خانگی', false, 'ساکنان', ['no' => 'ندارد', 'yes' => 'دارد']),
            self::integer('bedrooms_count', 'تعداد خواب', false, 'موقعیت و ساختار', 0, 50),
            ...$common,
            self::select('orientation', 'جهت واحد', false, 'موقعیت و ساختار', self::ORIENTATIONS),
            self::select('kitchen', 'آشپزخانه', false, 'موقعیت و ساختار', ['open' => 'اپن', 'closed' => 'بسته']),
            self::pick('amenities', 'امکانات واحد', ['balcony' => 'بالکن', 'terrace' => 'تراس', 'yard' => 'حیاط اختصاصی', 'master_room' => 'اتاق مستر', 'jacuzzi' => 'جکوزی', 'wardrobe' => 'کمد دیواری', 'video_intercom' => 'آیفون تصویری', 'security_door' => 'در ضدسرقت', 'phone_line' => 'خط تلفن', 'internet' => 'اینترنت', 'alarm' => 'دزدگیر', 'fireplace' => 'شومینه', 'smart_home' => 'خانه هوشمند', 'western_toilet' => 'توالت فرنگی', 'iranian_toilet' => 'توالت ایرانی', 'bath' => 'حمام', 'other' => 'سایر'], 'امکانات'),
            self::otherOf('amenities', self::text('amenities_other', 'امکانات دیگر', false, 'امکانات', max: 255, hint: 'مواردی که در فهرست نیست')),
            ...$systems,
            self::postalCode(),
            self::textarea('description', 'توضیحات', false, 'سایر', max: 2000),
        ];
    }

    /**
     * قواعدِ Laravel ِ همان فهرست.
     *
     * @param  list<Field>  $fields
     * @return array<string, list<mixed>>
     */
    public static function rules(array $fields): array
    {
        $rules = [];
        foreach ($fields as $field) {
            $base = [$field['required'] ? 'required' : 'nullable'];
            $range = isset($field['min'], $field['max']) ? ["between:{$field['min']},{$field['max']}"] : [];

            $rules[$field['name']] = match ($field['kind']) {
                'integer' => [...$base, 'integer', ...$range],
                'decimal' => [...$base, 'numeric', ...$range],
                'select' => [...$base, Rule::in(array_keys($field['options'] ?? []))],
                'multi', 'pick' => [...$base, 'array', 'max:'.count($field['options'] ?? [])],
                default => [...$base, 'string', 'max:'.($field['max'] ?? 255), ...(isset($field['pattern']) ? ['regex:~'.$field['pattern'].'~u'] : [])],
            };
            if (in_array($field['kind'], ['multi', 'pick'], true)) {
                $rules[$field['name'].'.*'] = ['string', 'distinct', Rule::in(array_keys($field['options'] ?? []))];
            }
        }

        return $rules;
    }

    /**
     * @param  list<Field>  $fields
     * @return array<string, string>
     */
    public static function labels(array $fields, bool $requiredOnly = false): array
    {
        return array_column($requiredOnly ? array_filter($fields, fn (array $f): bool => $f['required']) : $fields, 'label', 'name');
    }

    /**
     * @param  list<Field>  $fields
     * @return array<string, string>
     */
    public static function messages(array $fields): array
    {
        $messages = [];
        foreach ($fields as $field) {
            if (isset($field['patternMessage'])) {
                $messages[$field['name'].'.regex'] = $field['patternMessage'];
            }
        }

        return $messages;
    }

    /**
     * فهرستِ رابط: گزینه‌ها به‌صورتِ فهرست، تا ترتیبشان در JSON بماند (کلیدِ عددی در JavaScript جابه‌جا می‌شود).
     *
     * @param  list<Field>  $fields
     * @return list<array<string, mixed>>
     */
    public static function describe(array $fields): array
    {
        return array_map(fn (array $field): array => isset($field['options'])
            ? [...$field, 'options' => array_map(fn ($value, string $label): array => ['value' => (string) $value, 'label' => $label], array_keys($field['options']), $field['options'])]
            : $field, $fields);
    }

    /** @return Field */
    private static function text(string $name, string $label, bool $required, string $group, int $max = 255, ?string $pattern = null, ?string $patternMessage = null, ?string $chars = null, ?string $hint = null): array
    {
        return self::clean(['name' => $name, 'label' => $label, 'kind' => 'text', 'required' => $required, 'group' => $group, 'max' => $max, 'pattern' => $pattern, 'patternMessage' => $patternMessage, 'chars' => $chars, 'hint' => $hint]);
    }

    /** @return Field */
    private static function postalCode(): array
    {
        return self::text('postal_code', 'کد پستی', false, 'سایر', max: 10, pattern: '^[0-9]{10}$', patternMessage: 'کد پستی ده رقم است.', chars: self::DIGITS);
    }

    /** @return Field */
    private static function textarea(string $name, string $label, bool $required, string $group, int $max): array
    {
        return ['name' => $name, 'label' => $label, 'kind' => 'textarea', 'required' => $required, 'group' => $group, 'max' => $max];
    }

    /** @return Field */
    private static function integer(string $name, string $label, bool $required, string $group, int $min, int $max, ?string $hint = null): array
    {
        return self::clean(['name' => $name, 'label' => $label, 'kind' => 'integer', 'required' => $required, 'group' => $group, 'min' => $min, 'max' => $max, 'hint' => $hint]);
    }

    /** @return Field */
    private static function decimal(string $name, string $label, bool $required, string $group, int $min, int $max): array
    {
        return ['name' => $name, 'label' => $label, 'kind' => 'decimal', 'required' => $required, 'group' => $group, 'min' => $min, 'max' => $max];
    }

    /**
     * @param  array<int|string, string>  $options
     * @return Field
     */
    private static function select(string $name, string $label, bool $required, string $group, array $options): array
    {
        return ['name' => $name, 'label' => $label, 'kind' => 'select', 'required' => $required, 'group' => $group, 'options' => $options];
    }

    /**
     * @param  array<string, string>  $options
     * @return Field
     */
    private static function multi(string $name, string $label, array $options, string $group): array
    {
        return ['name' => $name, 'label' => $label, 'kind' => 'multi', 'required' => false, 'group' => $group, 'options' => $options];
    }

    /**
     * سلکت‌باکسی که چند گزینه می‌پذیرد؛ داده و قاعده‌اش همان `multi` است.
     *
     * @param  array<string, string>  $options
     * @return Field
     */
    private static function pick(string $name, string $label, array $options, string $group): array
    {
        return [...self::multi($name, $label, $options, $group), 'kind' => 'pick'];
    }

    /**
     * خانه‌ی «دیگر» ِ یک فهرست: فقط وقتی «سایر» انتخاب شده دیده می‌شود.
     *
     * @param  Field  $field
     * @return Field
     */
    private static function otherOf(string $list, array $field): array
    {
        return [...$field, 'showWhen' => ['field' => $list, 'value' => 'other']];
    }

    /**
     * @param  array<string, mixed>  $field
     * @return Field
     */
    private static function clean(array $field): array
    {
        /** @var Field */
        return array_filter($field, fn ($value): bool => $value !== null);
    }
}
