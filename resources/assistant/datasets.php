<?php

use App\Support\Jalali;

/*
 * جدول‌هایی که دستیار روی آن‌ها حساب می‌کند («جزئیات ۶»، بندِ ۳): بخشِ منو ← جدول‌هایش. بخشی که این‌جا نیست از ستون‌های همان
 * `catalog.php` خوانده می‌شود (`Understanding\Dataset`). داده و دسترسی همیشه مالِ همان صفحه است (`PageReader`).
 *
 *   get مسیر · list ردیف‌ها · noun/many نامِ یک ردیف و جمعش · words عبارت‌هایی که این جدول را نام می‌برند · like الگویی که قطعاً همین است
 *   fields همه‌ی ستون‌ها (کلید|قالب ← عنوان) · show ستون‌های جدولِ پاسخ · names نام‌های دیگرِ یک ستون
 *   roles نقشِ ستون: title who phone unit money time end next hour place type state text
 *   views حالت‌های ردیف: [الگو در پرسش، نامِ حالت («=» یعنی جای نام می‌نشیند)، کلید، شرط، مقدار]
 *   order «ترین» ِ ویژه: الگو ← [ستون، نزولی؟، نام] · measures ستونِ «بیشتر از ۱۰۰ متر» · where شرطِ همیشگی
 *   ask الگو ← ستونی که همان را می‌خواهد · tell ستون‌هایی که همیشه در جمله‌اند · most نامِ «بیشترین» و «کمترین» · single کلِ صفحه یک ردیف است
 *   merge ردیف‌های یک واحد یکی می‌شوند · moneyBy ستونِ مبلغ از روی پرسش · summed فهرستش هم جمع زده می‌شود · covers بازه‌ای که صفحه دارد
 *   window چطور بازه می‌گیرد: month یک ماه در هر خواندن، range از ماه تا ماه، days از روز تا روز، date یک روز، each درونِ هر ردیفِ جدولی دیگر
 *   span بازه‌ی پیش‌فرض (month یا year) · verb فعلِ جمله · total نامِ جمع · defer کارهایی که ماژولِ محاسبه‌ای بهتر می‌داند
 */

$paid = 'پرداخت شده|پرداخت کرد\S*|دادم|دادیم|داده ?(?:اند|ان)?(?!\pL)|دادن|دادند|تسویه شده|تسویه کرد\S*|پول داد\S*';
$unpaid = 'پرداخت نشده|پرداخت نکرد\S*|نپرداخت\S*|نداد\S*|تسویه ن\S*|معوق\S*|عقب ?افتاده|پرداخت نمی\S*|هنوز ندا\S*|باز(?!\pL)';

// واژه‌ها با «ا» سنجیده می‌شوند، نه «آ»
$months = str_replace('آ', 'ا', implode('|', Jalali::MONTHS));

$cases = [
    'fields' => ['title' => 'عنوان', 'statusLabel' => 'وضعیت', 'createdAt' => 'زمان ثبت', 'categoryLabel' => 'دسته', 'severityLabel' => 'شدت', 'unitLabel' => 'محل', 'occurredOn' => 'تاریخ وقوع', 'sender' => 'از طرف', 'number' => 'شماره‌ی پیگیری', 'visibilityLabel' => 'چه کسی می‌بیند'],
    'show' => ['title', 'statusLabel', 'createdAt', 'sender'],
    'roles' => ['title' => 'title', 'who' => 'sender', 'time' => 'createdAt', 'place' => 'unitLabel', 'unit' => 'unitLabel', 'type' => 'categoryLabel', 'state' => 'statusLabel'],
    'names' => ['severityLabel' => 'اهمیت، فوریت'], 'unitOr' => 'sender',
    'also' => 'رسید کجا', 'views' => [
        ['حل ?شده|رفع ?شده|بسته ?شده|تمام شده', 'حل‌شده', 'status', '=', 'resolved'],
        ['باز(?!\pL)|حل ?نشده|رفع ?نشده|بسته ?نشده|پیگیری نشده|رسیدگی نشده|فعال|مونده|مانده', 'حل‌نشده', 'status', '!=', 'resolved'],
        ['در حال (?:بررسی|پیگیری|رسیدگی)', 'در حال بررسی', 'status', '=', 'under_review'],
        ['فوری|مهم|شدید|شدت زیاد', 'مهم', 'severityLabel', 'like', 'زیاد|بحرانی|فوری'],
        ['(?:خودم|من)(?!\pL)|(?:\S+ )*که (?:\S+ )?(?:ثبت|ارسال)? ?(?:کردم|دادم|فرستادم|نوشتم)', 'از طرف شما', 'mine', '=', true],
    ],
    'verb' => 'ثبت شده',
];

$ledger = [
    'list' => 'rows', 'window' => 'range', 'span' => 'month', 'verb' => 'ثبت شده',
    'fields' => ['title' => 'عنوان', 'amount|money' => 'مبلغ', 'typeLabel' => 'دسته', 'date' => 'تاریخ', 'description' => 'توضیح', 'periodLabel' => 'ماه'],
    'show' => ['title', 'amount', 'typeLabel', 'date'],
    'roles' => ['title' => 'title', 'money' => 'amount|money', 'type' => 'typeLabel', 'time' => 'date', 'text' => 'description'],
];

$billRows = [
    'list' => 'rows', 'window' => 'range',
    'fields' => ['name' => 'قبض', 'unit' => 'واحد', 'payer' => 'پرداخت‌کننده', 'total|money' => 'مبلغ', 'paid|money' => 'پرداخت‌شده', 'remaining|money' => 'مانده', 'status' => 'وضعیت', 'period' => 'ماه', 'penalty|money' => 'جریمه', 'paidAt' => 'زمان پرداخت', 'method' => 'روش پرداخت'],
];

$managers = [[
    'get' => 'managers', 'list' => 'data', 'noun' => 'مدیر', 'not' => 'مالک|مستا?جر|ساکن|نگهبان|واحد \d', 'words' => 'مدیر، مدیران مجتمع، مدیر اصلی، مدیر فرعی، وظیفه مدیر، دسترسی مدیر، هیئت مدیره',
    'fields' => ['name' => 'نام', 'roleLabel' => 'سمت', 'phone' => 'تلفن', 'duties' => 'وظیفه', 'permissions|names' => 'دسترسی‌ها', 'isActive|bool' => 'فعال'],
    'show' => ['name', 'roleLabel', 'phone', 'duties'],
    'roles' => ['title' => 'name', 'phone' => 'phone', 'type' => 'roleLabel', 'who' => 'name'],
    'views' => [['مدیر\S* اصلی', '=مدیر اصلی', 'isPrimary', '=', true], ['مدیر\S* فرعی', '=مدیر فرعی', 'isPrimary', '=', false]],
    'names' => ['duties' => 'مسئولیت، کار'],
]];

$services = [[
    'get' => 'services', 'list' => 'data', 'noun' => 'سرویس دوره‌ای', 'many' => 'سرویس‌های دوره‌ای', 'words' => 'سرویس، سرویس دوره‌ای، نوبت سرویس، سرویس بعدی، سرویسکار، نظافت، موتورخانه، نظافتچی، تعمیر دوره‌ای',
    'fields' => ['title' => 'نام', 'next' => 'نوبت بعدی', 'startTime' => 'ساعت', 'contactName' => 'مجری', 'contactPhone' => 'تلفن', 'providerCompany' => 'شرکت', 'repeatLabel' => 'تکرار', 'categoryLabel' => 'نوع', 'estimatedCost|money' => 'هزینه‌ی تخمینی', 'statusLabel' => 'وضعیت', 'ratingAverage' => 'امتیاز (از ۵)', 'location' => 'محل', 'startDateLabel' => 'شروع', 'description' => 'توضیح'],
    'show' => ['title', 'next', 'startTime', 'contactName'],
    'roles' => ['title' => 'title', 'who' => 'contactName', 'phone' => 'contactPhone', 'money' => 'estimatedCost|money', 'next' => 'next', 'time' => 'next', 'hour' => 'startTime', 'place' => 'location', 'type' => 'categoryLabel', 'state' => 'statusLabel', 'text' => 'description'],
    'names' => ['contactName' => 'مسئول، سرویسکار، انجام‌دهنده', 'providerCompany' => 'شرکت مجری', 'ratingAverage' => 'امتیاز', 'repeatLabel' => 'چند وقت یک بار، هر چند وقت'],
    'views' => [['متوقف|غیر ?فعال|تعطیل', 'متوقف', 'status', '!=', 'active'], ['فعال', 'فعال', 'status', '=', 'active']],
    'order' => ['بهترین|\S* ?(?:بیشترین|بالاترین) امتیاز' => ['ratingAverage', true, 'بهترین']], 'sums' => false, 'total' => 'هزینه‌ی تخمینی سرویس‌ها', 'empty' => 'هنوز سرویس دوره‌ای ثبت نشده است.',
]];

$guards = [
    [
        'get' => 'guards/day', 'list' => 'shifts', 'window' => 'date', 'verb' => 'ثبت شده', 'noun' => 'شیفت نگهبانی', 'many' => 'شیفت‌های نگهبانی', 'words' => 'نگهبان امروز، نگهبان امشب، نگهبان فردا، نگهبان دیروز، شیفت امروز، شیفت فردا',
        'not' => 'تبلیغ', 'like' => '(?:امروز|امشب|فردا|پس ?فردا|دیشب|دیروز).{0,30}(?:نگهبان|شیفت|سرایدار)|(?:نگهبان|شیفت|سرایدار).{0,30}(?:امروز|امشب|فردا|دیشب|دیروز)|الان نگهبان|نگهبان الان',
        'fields' => ['people|names' => 'نگهبان', 'startTime' => 'از ساعت', 'endTime' => 'تا ساعت', 'people|phones' => 'تلفن', 'title' => 'عنوان', 'dateLabel' => 'روز', 'isNow|bool' => 'الان سر شیفت است'],
        'roles' => ['title' => 'people|names', 'who' => 'people|names', 'phone' => 'people|phones', 'hour' => 'startTime', 'time' => 'dateLabel'], 'also' => 'شب روز کشیک سر شیفت نگهبان', 'tell' => ['startTime', 'endTime'],
    ],
    [
        'get' => 'guards', 'list' => 'guards', 'noun' => 'نگهبانی', 'many' => 'نگهبانی‌ها', 'words' => 'نگهبان، نگهبانی، شیفت، شیفت نگهبان، امتیاز نگهبان، شماره نگهبان، تلفن نگهبان',
        'fields' => ['name' => 'نگهبان‌ها', 'title' => 'عنوان', 'shiftLabel' => 'شیفت', 'next.dateLabel' => 'شیفت بعدی', 'next.startTime' => 'از ساعت', 'next.endTime' => 'تا ساعت', 'people|phones' => 'تلفن', 'company' => 'شرکت', 'employment' => 'دوره‌ی کار', 'ratingAverage' => 'امتیاز (از ۵)'],
        'show' => ['name', 'shiftLabel', 'next.dateLabel', 'people'],
        'roles' => ['title' => 'name', 'who' => 'name', 'phone' => 'people|phones', 'next' => 'next.dateLabel', 'time' => 'next.dateLabel', 'hour' => 'next.startTime'], 'names' => ['ratingAverage' => 'امتیاز'],
    ],
];

$announcements = [[
    'get' => 'announcements', 'list' => 'data', 'noun' => 'اطلاعیه', 'many' => 'اطلاعیه‌ها', 'words' => 'اطلاعیه، خبر مجتمع، اطلاعیه جدید، خبر جدید',
    'fields' => ['title' => 'عنوان', 'body' => 'متن', 'publishedAt' => 'زمان', 'recipients' => 'گیرنده', 'expiresOnLabel' => 'تا تاریخ', 'isPinned|bool' => 'سنجاق‌شده'],
    'show' => ['title', 'publishedAt', 'body'],
    'roles' => ['title' => 'title', 'time' => 'publishedAt', 'text' => 'body', 'end' => 'expiresOnLabel'],
    'views' => [['خوانده ?نشده|نخوانده|نخونده|جدید', 'خوانده‌نشده', 'isRead', '=', false], ['سنجاق', 'سنجاق‌شده', 'isPinned', '=', true]], 'open' => '/announcements/list?focus={id}', 'empty' => 'اطلاعیه‌ای نیست.',
]];

$notifications = [[
    'get' => 'notifications/history', 'list' => 'items', 'noun' => 'اعلان', 'words' => 'اعلان، اعلان خوانده نشده، زنگوله، نوتیف',
    'fields' => ['title' => 'عنوان', 'excerpt' => 'متن', 'publishedAt' => 'زمان'], 'roles' => ['title' => 'title', 'text' => 'excerpt', 'time' => 'publishedAt'],
    'views' => [['خوانده ?نشده|نخوانده|نخونده|ندیده|جدید', 'خوانده‌نشده', 'isRead', '=', false]], 'empty' => 'اعلانی ندارید.',
]];

$messenger = [
    [
        'get' => 'messenger/conversations', 'list' => 'data', 'noun' => 'گفت‌وگو', 'many' => 'گفت‌وگوها', 'words' => 'پیام، پیام‌رسان، گفتگو، گروه، پیام خوانده نشده، پیام جدید، اخرین پیام',
        'not' => 'متن|خصوصی|نوشته|چطور', 'fields' => ['title' => 'گفت‌وگو', 'lastMessage.authorName' => 'از طرف', 'lastMessage.sentAt' => 'زمان', 'unreadCount|count' => 'خوانده‌نشده'], 'where' => [['lastMessage', 'set', null]], 'empty' => 'هنوز پیامی رد و بدل نشده است.',
        'roles' => ['title' => 'title', 'who' => 'lastMessage.authorName', 'time' => 'lastMessage.sentAt'],
        'views' => [['خوانده ?نشده|نخوانده|نخونده|جدید', 'با پیام خوانده‌نشده', 'unreadCount', '>', 0]], 'open' => '/messenger/{id}', 'also' => 'پیام پیامرسان داد فرستاده',
    ],
    [
        'get' => 'dashboard', 'list' => 'openPolls', 'noun' => 'نظرسنجی باز', 'many' => 'نظرسنجی‌های باز', 'words' => 'نظرسنجی، رای گیری، رای', 'like' => 'نظر ?سنجی|رای ?گیری',
        'fields' => ['question' => 'سؤال', 'totalVotes|count' => 'رأی‌ها', 'turnoutPercent|percent' => 'مشارکت', 'voterScopeLabel' => 'رأی‌دهندگان', 'closesAt' => 'مهلت'],
        'roles' => ['title' => 'question', 'end' => 'closesAt', 'time' => 'closesAt'], 'also' => 'باز فعال', 'sums' => false, 'empty' => 'نظرسنجی بازی نیست.',
    ],
];

$rules = [
    [
        'get' => 'rules', 'list' => 'hours.days', 'noun' => 'روز کاری', 'many' => 'روزهای کاری', 'words' => 'ساعت کاری، ساعات کاری، باز بودن مجتمع، ساعت کاری مجتمع، ساعت باز', 'not' => 'سکوت|استخر|سالن|باشگاه|سونا|روف|مشاع|سرویس|نگهبان|شیفت|قبض|فضا|تبلیغ|شکایت|خسارت|تیکت|نظر ?سنجی|حساب', 'like' => '(?:\S*شنبه|جمعه|امروز|فردا)\S* .*(?:باز|بسته|تعطیل)|(?:باز|تعطیل)(?:یم|ه|ین)(?!\pL)|ساعت\S* کار\S*|(?:کی|چه ساعتی|ساعت چند|تا کی) (?:باز|بسته|تعطیل)|مجتمع (?:کی )?(?:باز|بسته|تعطیل)|(?:باز|بسته|تعطیل) ?است$|(?:بازه|تعطیله)$',
        'fields' => ['label' => 'روز', 'from' => 'از', 'to' => 'تا'], 'roles' => ['title' => 'label', 'hour' => 'from'], 'tell' => ['from', 'to'], 'weekday' => 'label', 'where' => [['from', 'set', null]], 'also' => 'کار باز بسته تعطیل', 'empty' => 'ساعات کاری مجتمع ثبت نشده است.',
    ],
    [
        'get' => 'rules', 'list' => 'rules', 'noun' => 'قانون', 'many' => 'قوانین', 'words' => 'قانون، قوانین مجتمع، مقررات، ایین نامه', 'fields' => ['title' => 'عنوان', 'body' => 'متن', 'publishedAt' => 'زمان ثبت'],
        'show' => ['title', 'body'], 'roles' => ['title' => 'title', 'text' => 'body', 'time' => 'publishedAt'], 'empty' => 'هنوز قانونی نوشته نشده است.',
    ],
    [
        'get' => 'rules', 'list' => 'data', 'noun' => 'پست', 'words' => 'پست، تابلوی مجتمع', 'fields' => ['title' => 'عنوان', 'body' => 'متن', 'publishedAt' => 'زمان'],
        'show' => ['title', 'body', 'publishedAt'], 'roles' => ['title' => 'title', 'text' => 'body', 'time' => 'publishedAt'], 'empty' => 'هنوز پستی منتشر نشده است.',
    ],
];

$amenities = [
    [
        'get' => 'amenities', 'list' => 'data', 'noun' => 'مشاع', 'many' => 'مشاعات', 'like' => '(?:مهلت|برای|وقت) لغو|لغو رزرو', 'words' => 'مشاع، مشاعات، استخر، سالن، روف گاردن، باشگاه، سونا، سالن اجتماعات، ظرفیت استخر',
        'fields' => ['name' => 'نام', 'kindLabel' => 'نوع', 'location' => 'محل', 'capacity|count' => 'ظرفیت', 'schedule|hours' => 'ساعت باز بودن', 'days|names' => 'روزهای باز', 'slotMinutes|count' => 'مدت نوبت (دقیقه)', 'slotsPerDay|count' => 'سقف نوبت هر نفر در روز', 'advanceDays|count' => 'رزرو از چند روز قبل', 'cancelHours|count' => 'مهلت لغو (ساعت)', 'description' => 'توضیح', 'isActive|bool' => 'رزرو می‌پذیرد', 'upcomingCount|count' => 'رزروهای پیش رو'],
        'show' => ['name', 'location', 'capacity', 'days'], 'roles' => ['title' => 'name', 'place' => 'location', 'type' => 'kindLabel', 'text' => 'description', 'hour' => 'schedule|hours'],
        'also' => 'باز بسته روز', 'not' => 'رزرو(?!.*(?:لغو|می ?پذیر|از چند|هر نفر|چند روز قبل|چند ساعت))|نوبت من', 'ask' => ['.*لغو' => 'cancelHours|count', '.*(?:چند روز قبل|از چند روز)' => 'advanceDays|count', '.*(?:باز(?!دید)|بسته|تعطیل|چه روز|روزا|ساعت)' => 'schedule|hours'], 'names' => ['days' => 'چه روزهایی، روز', 'cancelHours' => 'لغو'], 'order' => ['بزرگ ?ترین|(?:بیشترین|بالاترین) ظرفیت' => ['capacity|count', true, 'بزرگ‌ترین']], 'views' => [['غیر ?فعال|بسته', 'بسته', 'isActive', '=', false]], 'open' => '/amenities/{id}', 'empty' => 'هنوز مشاعی برای رزرو ساخته نشده است.',
    ],
    [
        'get' => 'amenities/{id}/bookings', 'each' => ['amenities', 'data', 'name'], 'window' => 'each', 'for' => ['manager', 'platform'], 'list' => 'data', 'noun' => 'رزرو', 'not' => '(?:مهلت|برای) لغو|لغو.*(?:وقت|مهلت|چند ساعت)', 'words' => 'رزرو، رزروها، رزرو مشاعات، رزرو استخر، رزرو سالن، رزروکننده',
        'like' => 'رزرو', 'fields' => ['person' => 'نام', 'amenity' => 'مشاع', 'date' => 'تاریخ', 'time' => 'ساعت', 'unit' => 'واحد', 'statusLabel' => 'وضعیت', 'weekday' => 'روز', 'phone' => 'تلفن'],
        'show' => ['person', 'amenity', 'date', 'time'], 'roles' => ['title' => 'person', 'who' => 'person', 'time' => 'date', 'next' => 'date', 'hour' => 'time', 'unit' => 'unit', 'type' => 'amenity', 'phone' => 'phone', 'state' => 'statusLabel'],
        'views' => [['لغو', 'لغوشده', 'status', '=', 'cancelled']], 'link' => '/amenities/manage', 'verb' => 'ثبت شده', 'sensitive' => true,
    ],
    [
        'get' => 'amenities/bookings', 'for' => ['unit'], 'list' => 'data', 'noun' => 'رزرو', 'not' => '(?:مهلت|برای) لغو|لغو.*(?:وقت|مهلت|چند ساعت)', 'words' => 'رزرو، رزروهای من، رزرو من، نوبت من', 'like' => 'رزرو\S*|نوبت من',
        'fields' => ['amenity' => 'مشاع', 'weekday' => 'روز', 'date' => 'تاریخ', 'time' => 'ساعت', 'statusLabel' => 'وضعیت'], 'roles' => ['title' => 'amenity', 'time' => 'date', 'next' => 'date', 'hour' => 'time', 'state' => 'statusLabel'],
        'views' => [['لغو', 'لغوشده', 'status', '=', 'cancelled']], 'link' => '/amenities/mine', 'empty' => 'رزروی ندارید.',
    ],
];

$support = [[
    'get' => 'support/tickets', 'list' => 'data', 'noun' => 'تیکت', 'words' => 'تیکت، پشتیبانی، پاسخ پشتیبانی، تیکت من',
    'fields' => ['title' => 'عنوان', 'statusLabel' => 'وضعیت', 'topicLabel' => 'موضوع', 'createdAt' => 'ثبت', 'lastActivityAt' => 'آخرین تغییر', 'repliesCount|count' => 'پاسخ'],
    'roles' => ['title' => 'title', 'time' => 'createdAt', 'state' => 'statusLabel', 'type' => 'topicLabel'], 'views' => [['باز(?!\pL)|حل ?نشده', 'باز', 'status', '!=', 'closed'], ['بسته', 'بسته', 'status', '=', 'closed']], 'open' => '/tickets/{id}', 'empty' => 'هنوز تیکتی ثبت نکرده‌اید.',
]];

$phoneBook = [[
    'get' => 'phone-book', 'list' => 'items', 'noun' => 'شماره', 'many' => 'شماره‌های دفترچه تلفن', 'words' => 'دفترچه تلفن، شماره تلفن، مخاطب، شماره آسانسور، شماره لوله کش، شماره تعمیرکار، شماره ضروری، تلفن مهم، شماره آتش نشانی، شماره برق کار',
    'like' => '(?<!.)(?!.*(?:واحد|مجری|سرویس)).*(?:شماره|تلفن|موبایل)', 'not' => 'مالک|مستا?جر|ساکن|مدیر|نگهبان|کارت|پلاک|حساب|شبا|پیگیری|مجتمع|خودم|موبایلم|شماره ام|(?<!\pL)(?:من|اقای|خانم|جناب)(?!\pL)',
    'fields' => ['name' => 'نام', 'phone' => 'تلفن', 'role' => 'سمت'], 'roles' => ['title' => 'name', 'phone' => 'phone', 'type' => 'role'], 'sensitive' => true, 'empty' => 'شماره‌ای در دفترچه تلفن نیست.',
]];

$calendar = [
    [
        'get' => 'community-calendar', 'window' => 'days', 'list' => 'data', 'noun' => 'برنامه', 'words' => 'برنامه مجتمع، تقویم، برنامه، تقویم مجتمع، برنامه فردا، برنامه هفته', 'like' => '(?<!.)کار\S* (?:امروز|فردا|این هفته)|چه خبر\S*|چه برنامه\S*|برنامه (?:امروز|فردا|این هفته|هفته)',
        'fields' => ['title' => 'عنوان', 'date|day' => 'روز', 'time' => 'ساعت', 'subtitle' => 'توضیح'], 'roles' => ['title' => 'title', 'time' => 'date|day', 'next' => 'date|day', 'hour' => 'time'], 'also' => 'برنامه تقویم کار', 'empty' => 'برنامه‌ای در تقویم مجتمع نیست.',
    ],
    [
        'get' => 'reminders', 'window' => 'days', 'list' => 'data', 'noun' => 'یادآور', 'words' => 'یادآور، یادآوری، یادآورها، یادآور من، یادآور این هفته', 'like' => 'یاد ?اور',
        'fields' => ['title' => 'عنوان', 'dateLabel' => 'روز', 'remindTime' => 'ساعت یادآوری', 'repeatLabel' => 'تکرار', 'description' => 'توضیح'], 'roles' => ['title' => 'title', 'time' => 'dateLabel', 'next' => 'dateLabel', 'hour' => 'remindTime', 'text' => 'description'], 'empty' => 'یادآوری ندارید.',
    ],
];

return [
    'services' => $services,
    'guards' => $guards,
    'announcements' => $announcements,
    'notifications' => $notifications,
    'messenger' => $messenger,
    'rules' => $rules,
    'amenities' => $amenities,
    'support' => $support,
    'phone-book' => $phoneBook,
    'calendar' => $calendar,
    'managers' => $managers,
    'community-managers' => $managers,
    'incidents' => [['get' => 'incidents', 'list' => 'data', 'noun' => 'خسارت یا حادثه', 'many' => 'خسارات و حوادث', 'words' => 'خسارت، حادثه، خسارات و حوادث، نشتی، خرابی، تعمیر، خراب شدن', 'open' => '/incidents/{id}', 'empty' => 'خسارت یا حادثه‌ای ثبت نشده است.', ...$cases, 'also' => 'خسارت حادثه تعمیر رسید کجا']],
    'complaints' => [['get' => 'complaints', 'list' => 'data', 'noun' => 'شکایت', 'many' => 'شکایت‌ها', 'words' => 'شکایت، شکایات، سروصدا، مزاحمت، اعتراض', 'open' => '/complaints/{id}', 'empty' => 'شکایتی ثبت نشده است.', ...$cases]],

    'subscription' => [
        [
            'get' => 'subscription/manage', 'list' => '.', 'single' => true, 'noun' => 'اشتراک مجتمع', 'words' => 'اشتراک، پلن، پلن ما، اشتراک مجتمع، پایان اشتراک، روز مانده اشتراک', 'like' => '(?<!.)(?!.*(?:تمدید|ارتقا|قیمت|خرید|سابقه|تاریخچه|پرداخت)).*(?:پلن|اشتراک)\S*',
            'fields' => ['current.tierLabel' => 'پلن', 'current.endsAt' => 'پایان اشتراک', 'current.daysLeft|count' => 'روز باقی‌مانده', 'current.startsAt' => 'شروع اشتراک', 'units.current|count' => 'واحد فعلی', 'units.max|count' => 'سقف واحد پلن', 'current.active|bool' => 'فعال'],
            'roles' => ['title' => 'current.tierLabel', 'end' => 'current.endsAt', 'time' => 'current.startsAt', 'next' => 'current.endsAt', 'type' => 'current.tierLabel', 'state' => 'current.active|bool'],
            'ask' => ['.*(?:چند روز|روز مانده|چقدر مانده|چقدر مونده)' => 'current.daysLeft|count', '.*(?:تموم|تمام|پایان|منقضی|اعتبار|تا کی)' => 'current.endsAt', '.*(?:سقف|حداکثر)' => 'units.max|count', '.*(?:شروع|از کی)' => 'current.startsAt'],
            'names' => ['current.tierLabel' => 'پلن ما، چه پلن', 'current.endsAt' => 'تموم، تمام، پایان، منقضی', 'current.daysLeft' => 'چند روز، روز مانده', 'units.max' => 'سقف واحد، چند واحد'],
        ],
    ],
    'complex-information' => [
        [
            'get' => 'complex/information', 'list' => '.', 'single' => true, 'noun' => 'مشخصات مجتمع', 'words' => 'مشخصات مجتمع، شهر مجتمع، نوع مجتمع', 'ask' => ['(?:اسم|نام) ' => 'information.name', '\S* ?(?:کجا|ادرس|نشانی)' => 'information.address'],
            'like' => '(?<!.)(?!.*(?:واحد|فضا|استخر|سالن|تبلیغ|\d)).*(?:(?:ادرس|نشانی)\S* (?:مجتمع|ما|اینجا|ساختمان)|(?:اسم|نام) (?:مجتمع|ساختمان)|تلفن مجتمع|چند (?:تا )?(?:طبقه|بلوک|ساختمان)|تعداد (?:طبق|بلوک|ساختمان)\S*|مجتمع (?:چند طبقه|کجا)\S*)',
            'fields' => ['information.name' => 'نام مجتمع', 'information.typeLabel' => 'نوع', 'information.address' => 'آدرس', 'information.city' => 'شهر', 'information.phone' => 'تلفن مجتمع', 'values.floors_count|count' => 'تعداد طبقات', 'derived.blocks|count' => 'بلوک', 'derived.buildings|count' => 'ساختمان', 'derived.units|count' => 'واحد', 'derived.managers|names' => 'مدیران'],
            'roles' => ['title' => 'information.name', 'place' => 'information.address', 'where' => 'information.address', 'phone' => 'information.phone', 'type' => 'information.typeLabel'], 'names' => ['values.floors_count' => 'طبقه'],
        ],
        [
            'get' => 'settings', 'list' => '.', 'single' => true, 'noun' => 'دریافت پرداخت مجتمع', 'words' => 'درگاه، درگاه پرداخت', 'ask' => ['شماره کارت' => 'settings.card_number', 'صاحب کارت|\S* ?به نام کی' => 'settings.card_holder', 'درگاه|پرداخت (?:اینترنتی|انلاین)' => 'onlineBills.enabled|active'], 'like' => 'درگاه\S*|پرداخت (?:اینترنتی|انلاین)\S* .*فعال|شماره کارت|صاحب کارت',
            'fields' => ['onlineBills.enabled|active' => 'پرداخت اینترنتی قبض', 'settings.card_number' => 'شماره کارت', 'settings.card_holder' => 'به نام', 'settings.card_bank' => 'بانک', 'settings.messenger_enabled|bool' => 'پیام‌رسان داخلی'],
            'roles' => ['title' => 'onlineBills.enabled|active'],
        ],
    ],

    // ── مدیر ─────────────────────────────────────────────────────────────────────────────────────────
    'residents' => [
        [
            'get' => 'units', 'list' => 'data', 'not' => 'مشخصات|اطلاعات|اجاره\S*(?! ?(?:ای|رفته|داده|نشین))(?! ?(?:شده|است))', 'noun' => 'واحد', 'many' => 'واحدها', 'ask' => ['.*(?:چند|تعداد) نفر.*واحد \d|.*واحد \d.*(?:چند|تعداد) نفر' => 'residentsCount|count', '.*واحد \d.*(?:چند متر|متراژ|مساحت)|.*(?:متراژ|مساحت).*واحد \d' => 'area|area'], 'also' => 'زندگی ساکن طبقه', 'equals' => ['طبقه (\d+)' => 'floor'],
            'like' => 'واحد \d+.*(?:متر|طبقه|پارکینگ|انبار|چند نفر)|(?:طبقه \d+|پارکینگ|انباری|متراژ|مساحت|نفرات).*(?:واحد|کیا|چه کس|کیست|داریم|دارد|داره|ندار)|(?:کدام|کدوم|چه|چند) واحد\S* (?!.*(?:قبض|شارژ|بدهی|بدهکار|اجاره|پرداخت|داده|نداد|خرج|هزینه|رزرو|شکایت)).*(?:خالی|پر|متر|پارکینگ|انبار|بزرگ|کوچک)',
            'moneyBy' => ['.*(?:متراژ|مساحت|چند متر)' => 'area|area', '.*پارکینگ' => 'parkingCount|count', '.*انباری?' => 'storageCount|count', '.*(?:نفرات|جمعیت)' => 'residentsCount|count'], 'words' => 'واحد، تعداد واحد، واحد خالی، مساحت واحد، بزرگ واحد',
            'fields' => ['unitNumber' => 'واحد', 'occupancyLabel' => 'وضعیت', 'person' => 'ساکن', 'area|area' => 'متراژ', 'floor|floor' => 'طبقه', 'buildingName' => 'ساختمان', 'residentsCount|count' => 'تعداد نفرات', 'parkingCount|count' => 'پارکینگ', 'storageCount|count' => 'انباری', 'balance|money' => 'بدهی', 'owner' => 'مالک', 'tenant' => 'مستأجر', 'personPhone' => 'تلفن ساکن', 'notes' => 'یادداشت'],
            'show' => ['unitNumber', 'occupancyLabel', 'person', 'area'], 'titled' => 'واحد ', 'sums' => false, 'sensitive' => true, 'count' => 'مجتمع {n} دارد',
            'roles' => ['title' => 'unitNumber', 'unit' => 'unitNumber', 'who' => 'person', 'whose' => 'owner', 'phone' => 'personPhone', 'state' => 'occupancyLabel', 'place' => 'floor|floor', 'type' => 'occupancyLabel'],
            'join' => ['residents', 'data', 'units.*.label', 'unitNumber'], 'measures' => ['متر' => 'area|area', 'نفر' => 'residentsCount|count', '' => 'area|area'], 'names' => ['residentsCount' => 'چند نفر، نفرات', 'area' => 'مساحت، متراژ، متر'],
            'views' => [['پارکینگ (?:\S+ )?ندار\S*|(?:بدون|بی) پارکینگ', 'بدون پارکینگ', 'parkingCount', '=', 0], ['انباری? (?:\S+ )?ندار\S*|(?:بدون|بی) انباری?', 'بدون انباری', 'storageCount', '=', 0], ['خالی|بی ?سکنه|تخلیه', 'خالی', 'occupancyStatus', '=', 'vacant'], ['اجاره ?(?:ای|رفته|داده)|مستاجر ?نشین|دست مستاجر', 'اجاره‌داده‌شده', 'occupancyStatus', '=', 'rented'], ['مالک ?نشین|دست مالک|خود مالک', 'مالک‌نشین', 'occupancyStatus', '=', 'owner_occupied'], ['پر(?!\pL)|سکنه ?دار', 'پر', 'occupancyStatus', '!=', 'vacant'], ['بدهکار|بدهی ?دار', 'بدهکار', 'balance', '>', 0]],
            'order' => ['بزرگ ?ترین?|بیشترین (?:متراژ|مساحت|متر)' => ['area|area', true, 'بزرگ‌ترین'], 'کوچک ?ترین?|کمترین (?:متراژ|مساحت|متر)' => ['area|area', false, 'کوچک‌ترین'], 'پر ?جمعیت|شلوغ ?ترین|بیشترین (?:نفر|جمعیت)' => ['residentsCount|count', true, 'پرجمعیت‌ترین']],
        ],
        [
            'get' => 'residents', 'list' => 'data', 'noun' => 'ساکن', 'many' => 'ساکنین', 'like' => '(?<!.)(?!.*(?:نشین|بدهی|بدهکار|اجاره|قرارداد|حذف|قبلی|سابق|تبلیغ)).*(?:(?:مالک|مستا?جر|ساکن)\S*|(?:چند|تعداد) (?:نفر|عضو|ادم)\S*.*(?:مجتمع|ساختمان|اینجا|عضو|هست|داریم))', 'also' => 'مالک مستاجر ساکن نفر', 'words' => 'ساکن، ساکنین، عضو مجتمع، اعضای مجتمع، مالک، مستاجر، صاحبان واحد، لیست مالک، لیست مستاجر، کسبوکار، چند نفر عضو',
            'fields' => ['name' => 'نام', 'units|names' => 'واحد', 'roleLabel' => 'نقش', 'phone' => 'موبایل', 'businessName' => 'کسب‌وکار', 'businessType' => 'نوع کسب‌وکار', 'isActive|bool' => 'فعال'],
            'show' => ['name', 'units', 'roleLabel', 'phone'], 'roles' => ['title' => 'name', 'who' => 'name', 'unit' => 'units|names', 'phone' => 'phone', 'type' => 'businessType'], 'names' => ['businessName' => 'مغازه، شغل'], 'open' => '/residents/{id}', 'count' => 'مجتمع {n} دارد',
            'views' => [['مالک\S*', '=مالک', 'role', '=', 'owner'], ['مستا?جر\S*', '=مستأجر', 'role', '=', 'tenant'], ['غیر ?فعال', 'غیرفعال', 'isActive', '=', false], ['بدون (?:شماره|موبایل|تلفن)', 'بدون شماره', 'phone', 'empty']],
        ],
        [
            'get' => 'residents/removed', 'list' => 'data', 'noun' => 'کاربر حذف‌شده', 'many' => 'کاربران حذف‌شده', 'words' => 'کاربر حذف شده، ساکن قبلی، مستاجر قبلی، مالک قبلی', 'like' => '(?:مستاجر|مالک|ساکن|عضو)\S* (?:قبلی|سابق|حذف ?شده)|حذف ?شده',
            'fields' => ['name' => 'نام', 'unit' => 'واحد', 'roleLabel' => 'نقش', 'removedAt' => 'زمان حذف', 'removedBy' => 'حذف‌کننده', 'phone' => 'موبایل'], 'roles' => ['title' => 'name', 'who' => 'name', 'time' => 'removedAt', 'unit' => 'unit', 'phone' => 'phone'], 'also' => 'قبل سابق حذف مستاجر مالک', 'link' => '/residents/removed', 'empty' => 'کسی از مجتمع حذف نشده است.',
        ],
    ],
    'bills' => [
        [
            'get' => 'units', 'list' => 'data', 'noun' => 'واحد بدهکار', 'many' => 'بدهی واحدها', 'words' => 'بدهی، بدهکار، بدهی واحد، مانده بدهی، بدهی مجتمع', 'like' => 'بدهکار\S*|بدهی\S*|طلب|(?<!.)(?!.*(?:قبض|شارژ|اب(?!\pL)|برق|گاز|ماه|رسید|رای)).*(?:کیا|کی|کس\S*|نفر|واحد\S*).*(?:نداد|نپرداخت|پرداخت نکرد)\S*',
            'fields' => ['unitNumber' => 'واحد', 'balance|money' => 'بدهی', 'person' => 'ساکن', 'personPhone' => 'تلفن'], 'titled' => 'واحد ', 'where' => [['balance', '>', 0]], 'sensitive' => true, 'verb' => 'هست', 'total' => 'بدهی واحدها',
            'roles' => ['title' => 'unitNumber', 'unit' => 'unitNumber', 'money' => 'balance|money', 'who' => 'person', 'phone' => 'personPhone'], 'join' => ['residents', 'data', 'units.*.label', 'unitNumber'], 'also' => 'پول داده بدهکارتر', 'empty' => 'هیچ واحدی بدهی باز ندارد.', 'most' => ['بدهکارترین واحد{=}', 'کم‌بدهی‌ترین واحد{=}'], 'tell' => ['balance|money'],
        ],
        [
            'get' => 'bill-batches', 'window' => 'month', 'span' => 'month', 'list' => 'items', 'noun' => 'قبض', 'many' => 'قبض‌ها', 'ratio' => ['collected|money', 'totalAmount|money', 'وصول شده'], 'like' => 'درصد.*(?:قبض|شارژ|وصول|پرداخت)|(?:قبض|شارژ|وصول).*درصد', 'words' => 'قبض، قبض و شارژ، صدور قبض، قبض صادر شده، شارژ، شارژ این ماه، شارژ ماهانه، قبض اب، قبض برق، قبض گاز، مهلت قبض، مهلت شارژ', 'verb' => 'صادر شده',
            'fields' => ['name' => 'نام', 'totalAmount|money' => 'مبلغ کل', 'typeLabel' => 'نوع', 'issuedAt' => 'صادرشده در', 'dueDate' => 'مهلت', 'collected|money' => 'پرداخت‌شده', 'paidCount|count' => 'واحد پرداخت‌کرده', 'unpaidCount|count' => 'واحد پرداخت‌نکرده', 'periodLabel' => 'ماه', 'payerLabel' => 'پرداخت‌کننده'],
            'show' => ['name', 'totalAmount', 'collected', 'dueDate'], 'roles' => ['title' => 'name', 'money' => 'totalAmount|money', 'time' => 'issuedAt', 'end' => 'dueDate', 'type' => 'typeLabel'], 'where' => [['isVoid', '!=', true]],
            'views' => [['مهلت گذشته|سررسید ?گذشته|عقب ?افتاده|معوق\S*', 'با مهلت گذشته', 'isOverdue', '=', true]], 'open' => '/payments/{id}', 'total' => 'مبلغ قبض‌های صادرشده', 'empty' => 'قبضی صادر نشده است.',
        ],
        [
            ...$billRows, 'get' => 'reports/bills', 'span' => 'month', 'noun' => 'سهم واحد', 'many' => 'سهم واحدها', 'words' => 'سهم واحد، قبض واحد، شارژ واحد، پرداخت قبض، پرداخت شارژ، جریمه دیرکرد', 'verb' => 'هست', 'sensitive' => true, 'total' => 'سهم واحدها',
            'merge' => ['when' => '\S* ?(?:نفر|کس|کیا|کی(?!\pL)|واحد)', 'noun' => 'واحد', 'key' => 'unit', 'sum' => ['total', 'paid', 'remaining', 'penalty'], 'names' => 'name'],
            'like' => '(?<!.)(?!.*(?:امروز|دیروز|پریروز|هفته|رسید|درصد|اخرین)).*(?:(?:قبض|شارژ|پول اب|پول برق|پول گاز).{0,40}(?:نداد|نپرداخت|پرداخت|داده|دادن|تسویه)\S*|(?:کدام|کدوم|چه) واحد\S* .{0,40}(?:نداد|نپرداخت|پرداخت|داده|تسویه)\S*|(?:چند|کیا|چه کس\S*|کی) .{0,40}(?:نداد|نپرداخت|پرداخت ن?کرد|ن?داده اند)\S*|شارژ واحد|قبض واحد)',
            'wide' => $unpaid, 'show' => ['unit', 'payer', 'name', 'remaining'], 'roles' => ['title' => 'unit', 'who' => 'payer', 'unit' => 'unit', 'money' => 'total|money', 'time' => 'period', 'state' => 'status', 'type' => 'name'], 'titled' => 'واحد ', 'link' => '/payments', 'also' => 'واحد قبض پول نکرده نداده ندادن نپرداخته داده پرداخت',
            'views' => [[$unpaid, '=قبض پرداخت‌نشده', 'remaining', '>', 0], [$paid, '=قبض پرداخت‌شده', 'remaining', '<=', 0]], 'moneyBy' => [$unpaid => 'remaining|money'],
        ],
    ],
    'payments' => [
        [
            'get' => 'payments', 'list' => 'pending', 'not' => '(?:کجا|چه مرحله\S*) رسید|رسیدگی|نرسید', 'noun' => 'رسید در انتظار تأیید', 'many' => 'رسیدهای در انتظار تأیید', 'words' => 'رسید، رسید در انتظار، تایید رسید، بررسی پرداخت، پرداخت در انتظار، رسید تایید نشده', 'like' => 'رسید\S*|(?:منتظر|در انتظار) تایید',
            'fields' => ['payerName' => 'پرداخت‌کننده', 'unitLabel' => 'واحد', 'amount|money' => 'مبلغ', 'billName' => 'قبض', 'createdAt' => 'زمان'], 'roles' => ['title' => 'payerName', 'who' => 'payerName', 'unit' => 'unitLabel', 'money' => 'amount|money', 'time' => 'createdAt', 'type' => 'billName'], 'also' => 'رسید انتظار منتظر تایید', 'empty' => 'رسیدی در انتظار تأیید نیست.',
        ],
        [
            'get' => 'payments/history', 'window' => 'month', 'span' => 'month', 'list' => 'items', 'noun' => 'پرداخت', 'many' => 'پرداخت‌ها', 'words' => 'پرداخت، پرداخت‌های واحدها، واریز، تاریخچه پرداخت، پرداخت امروز، اخرین پرداخت', 'verb' => 'ثبت شده', 'total' => 'پرداخت‌های واحدها',
            'not' => 'درصد|نداد|نپرداخت|پرداخت ن[کش]', 'like' => 'درامد\S* (?:از )?شارژ|(?:شارژ|قبض)\S* (?:\S+ )?(?:گرفتیم|جمع کرد|دریافت کرد)\S*|شارژ\S* وصول\S*|اخرین .{0,20}پرداخت\S*|(?:پول|مبلغ) (?:گرفت|جمع|دریافت|واریز)\S*|چقدر (?:جمع|گرفت|دریافت|واریز|وصول)\S*|جمع شده|وصول\S*|(?:امروز|دیروز|این هفته).{0,30}(?:پرداخت|واریز)\S*|(?:پرداخت|واریز)\S*.{0,30}(?:امروز|دیروز|این هفته)|چه کسی .{0,20}پرداخت کرد',
            'fields' => ['payerName' => 'پرداخت‌کننده', 'unitLabel' => 'واحد', 'amount|money' => 'مبلغ', 'paidAt' => 'زمان', 'billName' => 'قبض', 'methodLabel' => 'روش', 'trackingCode' => 'کد پیگیری'], 'show' => ['payerName', 'unitLabel', 'amount', 'paidAt'],
            'roles' => ['title' => 'payerName', 'who' => 'payerName', 'unit' => 'unitLabel', 'money' => 'amount|money', 'time' => 'paidAt', 'type' => 'billName'], 'link' => '/payments/history', 'also' => 'درامد شارژ پول جمع گرفتن داده پرداخت دریافت درامد وصول واریز',
            'views' => [['نقدی|دستی', 'نقدی', 'method', '=', 'cash'], ['انلاین|اینترنتی|درگاه', 'اینترنتی', 'method', '=', 'online'], ['کارت به کارت|با رسید', 'کارت‌به‌کارت', 'method', '=', 'receipt']], 'empty' => 'پرداختی ثبت نشده است.',
        ],
        [
            'get' => 'refunds', 'list' => 'refunds', 'noun' => 'بازپرداخت معوق', 'many' => 'بازپرداخت‌های معوق', 'words' => 'بازپرداخت، برگرداندن مبلغ، مازاد پرداخت', 'like' => 'باز ?پرداخت\S*',
            'fields' => ['payerName' => 'نام', 'unitLabel' => 'واحد', 'amount|money' => 'مبلغ', 'reasonLabel' => 'دلیل', 'createdAt' => 'زمان', 'payerPhone' => 'تلفن'], 'roles' => ['title' => 'payerName', 'who' => 'payerName', 'unit' => 'unitLabel', 'money' => 'amount|money', 'time' => 'createdAt', 'phone' => 'payerPhone'], 'also' => 'معوق', 'empty' => 'بازپرداخت معوقی نیست.',
        ],
    ],
    'dashboard' => [
        [
            'get' => 'dashboard', 'for' => ['manager'], 'list' => '.', 'single' => true, 'not' => $months.'|ماه (?:قبل|پیش|گذشته)|سال|پارسال', 'noun' => 'خلاصه‌ی مالی مجتمع', 'words' => 'وضعیت مالی، خلاصه مالی، اوضاع مالی', 'like' => '(?:وضعیت|وضع|خلاصه|اوضاع|گزارش) (?:کلی |فعلی |وضعیت )?مالی',
            'fields' => ['periodLabel' => 'ماه', 'income|money' => 'درآمد این ماه', 'expense|money' => 'هزینه این ماه', 'profit|money' => 'تراز این ماه', 'totalDebt|money' => 'بدهی واحدها', 'statusCounts.paid|count' => 'قبض پرداخت‌شده', 'statusCounts.unpaid|count' => 'قبض پرداخت‌نشده'],
            'compute' => ['profit' => ['income', 'expense']], 'roles' => ['title' => 'periodLabel'], 'tell' => ['income|money', 'expense|money', 'totalDebt|money'],
        ],
        [
            'get' => 'dashboard', 'for' => ['manager'], 'list' => 'trend', 'noun' => 'ماه', 'many' => 'تراز مجتمع', 'words' => 'سود، زیان، سود مجتمع، تراز، درآمد منهای هزینه، درآمد و هزینه، دخل و خرج، مانده ماه', 'like' => '(?:وضعیت|وضع|خلاصه|اوضاع|گزارش) (?:کلی |فعلی )?مالی .{0,30}(?:'.$months.'|ماه|سال)|سود\S*|ضرر\S*|زیان\S*|تراز\S*|درامد\S* (?:منهای|و) هزینه\S*|هزینه\S* و درامد\S*|دخل و خرج|(?:کدام|کدوم|چه) ماه.{0,30}درامد|درامد.{0,30}نسبت',
            'ask' => ['.*منهای' => 'profit|money'], 'summed' => true, 'covers' => '۶ ماه اخیر', 'total' => 'تراز مجتمع', 'sumsOf' => ['income|money', 'expense|money'], 'moneyBy' => ['(?!.*(?:هزینه|سود|ضرر|زیان|تراز|دخل)).*درامد' => 'income|money', '(?!.*(?:درامد|سود|ضرر|زیان|تراز|دخل)).*هزینه' => 'expense|money'],
            'window' => null, 'fields' => ['label' => 'ماه', 'income|money' => 'درآمد', 'expense|money' => 'هزینه', 'profit|money' => 'تراز (درآمد منهای هزینه)'], 'compute' => ['profit' => ['income', 'expense']],
            'roles' => ['title' => 'label', 'time' => 'label', 'money' => 'profit|money'], 'also' => 'درامد هزینه منهای دخل خرج مانده پول وضعیت گزارش خلاصه مالی', 'current' => true, 'tell' => ['income|money', 'expense|money'], 'titled' => '',
            'order' => ['.*(?:بیشترین|پر) ?(?:سود|تراز)' => ['profit|money', true, 'پرسودترین'], '.*(?:بیشترین|بیشتر|پر) ?درامد' => ['income|money', true, 'پردرآمدترین'], '.*(?:بیشترین|بیشتر|پر) ?هزینه' => ['expense|money', true, 'پرهزینه‌ترین']],
        ],
    ],
    'expenses' => [[...$ledger, 'get' => 'ledger/expenses/report', 'noun' => 'هزینه', 'like' => 'پر ?(?:هزینه|خرج)\S*|خرج\S*', 'many' => 'هزینه‌ها', 'words' => 'هزینه، هزینه مجتمع، دسته هزینه، ثبت هزینه، خرج', 'total' => 'هزینه‌های مجتمع', 'link' => '/expenses', 'empty' => 'هزینه‌ای ثبت نشده است.']],
    'incomes' => [[...$ledger, 'get' => 'ledger/incomes/report', 'noun' => 'درآمد', 'many' => 'درآمدها', 'words' => 'درآمد، درآمد مجتمع، دسته درآمد، ثبت درآمد', 'total' => 'درآمدهای جدا از شارژ', 'defer' => ['sum', 'list'], 'link' => '/incomes', 'empty' => 'درآمدی ثبت نشده است.']],
    'rent' => [[
        'get' => 'rents', 'list' => 'items', 'noun' => 'اجاره‌بها', 'many' => 'اجاره‌بهای واحدها', 'words' => 'اجاره، اجاره واحد، جدول اجاره، اجاره ماهانه',
        'fields' => ['unitNumber' => 'واحد', 'amountRial|money' => 'اجاره‌ی ماهانه', 'tenant' => 'مستأجر', 'owner' => 'مالک', 'business' => 'کسب‌وکار'], 'titled' => 'واحد ', 'sensitive' => true, 'verb' => 'ثبت شده',
        'roles' => ['title' => 'unitNumber', 'unit' => 'unitNumber', 'money' => 'amountRial|money', 'who' => 'tenant'], 'total' => 'اجاره‌بهای ماهانه',
        'views' => [['.*(?:تعیین|ثبت|مشخص) ن', 'تعیین‌نشده', 'amountRial', 'empty']],
    ]],
    'contracts' => [[
        'get' => 'contracts/people/{id}', 'each' => ['contracts/people', 'data', 'name'], 'window' => 'each', 'for' => ['manager', 'platform'], 'list' => 'units', 'noun' => 'قرارداد', 'many' => 'قراردادها', 'words' => 'پایان قرارداد، تمام شدن قرارداد، شروع قرارداد، تاریخ قرارداد، قرارداد اجاره، قرارداد واحد',
        'like' => 'قرارداد\S*(?!.*تبلیغ).{0,40}(?:تموم|تمام|پایان|منقضی|اتمام|سررسید|اعتبار|شروع|کی(?!\pL)|واحد \d)\S*|(?:پایان|اتمام|انقضا|تاریخ|شروع)\S* قرارداد\S*(?!.*تبلیغ)|\S* ?(?:زودتر|زودترین).{0,20}قرارداد', 'sensitive' => true,
        'fields' => ['parent' => 'نام', 'label' => 'واحد', 'terms.endsOn|day' => 'پایان قرارداد', 'terms.startsOn|day' => 'شروع قرارداد', 'terms.rentRial|money' => 'اجاره‌بهای قرارداد', 'relation' => 'نسبت', 'terms.note' => 'یادداشت'], 'where' => [['terms', 'set', null], ['current', '=', true]],
        'roles' => ['title' => 'parent', 'who' => 'parent', 'unit' => 'label', 'end' => 'terms.endsOn|day', 'next' => 'terms.endsOn|day', 'time' => 'terms.endsOn|day', 'money' => 'terms.rentRial|money', 'type' => 'relation'], 'sums' => false, 'also' => 'قرارداد تموم تمام پایان اتمام شروع اعتبار معتبر', 'link' => '/contracts/people', 'verb' => 'ثبت شده',
        'order' => ['.*(?:زودتر|زودترین|رو به پایان|رو به اتمام|در حال اتمام|نزدیک)' => ['terms.endsOn|day', null, '{x}ی که زودتر از همه تمام می‌شود']], 'empty' => 'مبلغ و تاریخ هیچ قراردادی ثبت نشده است.',
    ], [
        'get' => 'contracts/people', 'for' => ['manager', 'platform'], 'list' => 'data', 'noun' => 'نفر در فهرست قراردادها', 'many' => 'قراردادها', 'words' => 'قرارداد، قراردادها، ودیعه، پوشه قرارداد، سرقفلی',
        'fields' => ['name' => 'نام', 'unit' => 'واحد', 'relation' => 'نسبت', 'rentRial|money' => 'اجاره‌بهای قرارداد', 'phone' => 'موبایل'], 'roles' => ['title' => 'name', 'who' => 'name', 'unit' => 'unit', 'phone' => 'phone', 'money' => 'rentRial|money', 'type' => 'relation'], 'open' => '/contracts/people/{id}',
    ]],
    'ad-spaces' => [
        [
            'get' => 'ad-spaces', 'for' => ['manager', 'platform'], 'list' => 'data', 'noun' => 'فضای تبلیغاتی', 'many' => 'فضاهای تبلیغاتی', 'words' => 'فضای تبلیغ، فضای تبلیغاتی، تبلیغ، بیلبورد، جای تبلیغ، نمایشگر',
            'fields' => ['name' => 'نام', 'kindLabel' => 'نوع', 'statusLabel' => 'وضعیت', 'monthlyRial|money' => 'اجاره‌ی ماهانه', 'dailyRial|money' => 'اجاره‌ی روزانه', 'location' => 'محل', 'floor' => 'طبقه', 'capacity|count' => 'تعداد جا', 'freeFromLabel' => 'خالی از', 'widthCm|count' => 'عرض (سانتی‌متر)', 'heightCm|count' => 'ارتفاع (سانتی‌متر)', 'priceRial|money' => 'قیمت'],
            'show' => ['name', 'statusLabel', 'monthlyRial', 'location'], 'roles' => ['title' => 'name', 'money' => 'monthlyRial|money', 'place' => 'location', 'type' => 'kindLabel', 'state' => 'statusLabel'], 'names' => ['widthCm' => 'اندازه، ابعاد', 'heightCm' => 'اندازه، ابعاد'], 'sums' => false,
            'views' => [['خالی|ازاد', 'خالی', 'outsideFree', '>', 0], ['پر(?!\pL)|در حال نمایش|اجاره رفته', 'در حال نمایش', 'statusLabel', 'like', 'نمایش|پر|فروخته']], 'open' => '/ad-spaces/{id}', 'empty' => 'هنوز فضای تبلیغاتی ساخته نشده است.',
        ],
        [
            'get' => 'ad-spaces/contracts', 'for' => ['manager', 'platform'], 'list' => 'data', 'noun' => 'قرارداد تبلیغ', 'many' => 'قراردادهای تبلیغ', 'words' => 'قرارداد، قرارداد تبلیغ، قراردادهای تبلیغاتی، برند، تبلیغ جاری، مشتری تبلیغ', 'like' => 'قرارداد\S* تبلیغ\S*|(?:روی|رو) .*چه تبلیغ\S*|تبلیغ\S* (?:کی|چه کس\S*|کدام|کدوم) ', 'also' => 'قرارداد تبلیغ تموم تمام پایان روی',
            'fields' => ['brand' => 'برند', 'spaceName' => 'فضا', 'amountRial|money' => 'مبلغ', 'endLabel' => 'پایان', 'startLabel' => 'شروع', 'statusLabel' => 'وضعیت', 'paidRial|money' => 'پرداخت‌شده', 'leftRial|money' => 'مانده', 'contactName' => 'رابط', 'contactPhone' => 'تلفن', 'showDays' => 'روزها', 'showHours' => 'ساعت نمایش'],
            'show' => ['brand', 'spaceName', 'amountRial', 'endLabel'], 'roles' => ['title' => 'brand', 'who' => 'contactName', 'phone' => 'contactPhone', 'money' => 'amountRial|money', 'time' => 'startLabel', 'end' => 'endLabel', 'type' => 'spaceName', 'state' => 'statusLabel'], 'link' => '/ad-spaces/contracts', 'empty' => 'قرارداد تبلیغی ثبت نشده است.',
        ],
        [
            'get' => 'my-ad-spaces', 'for' => ['unit'], 'list' => 'data', 'noun' => 'فضای تبلیغاتی', 'many' => 'فضاهای تبلیغاتی', 'words' => 'فضای تبلیغ، فضای تبلیغاتی، تبلیغ، بیلبورد، جای تبلیغ، نمایشگر',
            'fields' => ['name' => 'نام', 'priceRial|money' => 'قیمت هر جا', 'freePlaces|count' => 'جای خالی', 'periodDays|count' => 'مدت (روز)', 'location' => 'محل', 'floor' => 'طبقه', 'kindLabel' => 'نوع', 'freeFromLabel' => 'خالی از', 'widthCm|count' => 'عرض (سانتی‌متر)', 'heightCm|count' => 'ارتفاع (سانتی‌متر)'],
            'show' => ['name', 'priceRial', 'freePlaces', 'location'], 'roles' => ['title' => 'name', 'money' => 'priceRial|money', 'place' => 'location', 'type' => 'kindLabel'], 'sums' => false, 'views' => [['خالی|ازاد', 'خالی', 'freePlaces', '>', 0]], 'open' => '/ad-spaces/{id}', 'empty' => 'مدیر هنوز جای تبلیغی برای واحدها نگذاشته است.',
        ],
    ],
    'invitations' => [
        [
            'get' => 'received-requests', 'list' => 'data', 'found' => true, 'noun' => 'درخواست عضویت', 'many' => 'درخواست‌های عضویت', 'words' => 'درخواست عضویت، درخواست رسیده، درخواست‌های رسیده، منتظر تایید', 'like' => 'درخواست\S*',
            'fields' => ['name' => 'نام', 'phone' => 'موبایل', 'createdAt|date' => 'زمان'], 'roles' => ['title' => 'name', 'who' => 'name', 'phone' => 'phone', 'time' => 'createdAt|date'], 'sensitive' => true, 'also' => 'انتظار منتظر تایید', 'link' => '/invitations/received', 'empty' => 'درخواست عضویتی در انتظار تأیید نیست.',
        ],
        [
            'get' => 'sent-invitations', 'list' => 'data', 'noun' => 'دعوت بی‌پاسخ', 'many' => 'دعوت‌های بی‌پاسخ', 'words' => 'دعوت، دعوتنامه، دعوت فرستاده، دعوت بی‌پاسخ', 'like' => 'دعوت شد\S*|دعوت\S* (?:بی ?پاسخ|فرستاده|ارسال)\S*',
            'fields' => ['name' => 'نام', 'phone' => 'موبایل', 'unitLabel' => 'واحد', 'roleLabel' => 'نقش', 'statusLabel' => 'وضعیت', 'expiresAt' => 'اعتبار تا'], 'roles' => ['title' => 'phone', 'who' => 'name', 'unit' => 'unitLabel', 'phone' => 'phone', 'end' => 'expiresAt'], 'sensitive' => true, 'also' => 'جواب پاسخ نداده ندادن قبول', 'link' => '/invitations/send', 'empty' => 'دعوتی در انتظار پاسخ نیست.',
        ],
    ],

    // ── واحد ─────────────────────────────────────────────────────────────────────────────────────────
    'my-bills' => [
        [
            'get' => 'my-bills', 'list' => 'data', 'noun' => 'صورت‌حساب', 'many' => 'صورت‌حساب‌ها', 'words' => 'صورتحساب، قبض، قبض من، شارژ، شارژ من، بدهی، بدهی من، اجاره من، مهلت پرداخت، قبض پرداخت نشده', 'like' => 'بدهی\S*|بدهکار\S*|قبض\S*|شارژ\S*|جریمه\S* (?:دارم|من|چقدر|دادم)|اجاره\S* (?:من|این ماه|چقدر|چنده)|(?:چقدر|چه مبلغ\S*) باید|باید .{0,20}پرداخت',
            'fields' => ['name' => 'نام', 'remaining|money' => 'مانده', 'totalAmount|money' => 'مبلغ', 'dueDate' => 'مهلت', 'statusLabel' => 'وضعیت', 'periodLabel' => 'ماه', 'issuedAt' => 'صادرشده در', 'paidAmount|money' => 'پرداخت‌شده', 'penaltyAmount|money' => 'جریمه', 'typeLabel' => 'نوع', 'unitLabel' => 'واحد'],
            'show' => ['name', 'remaining', 'dueDate', 'statusLabel'], 'roles' => ['title' => 'name', 'money' => 'totalAmount|money', 'time' => 'issuedAt', 'end' => 'dueDate', 'type' => 'typeLabel', 'state' => 'statusLabel', 'unit' => 'unitLabel'], 'verb' => 'دارید', 'own' => true, 'total' => 'صورت‌حساب‌های شما', 'totals' => [$unpaid.'|بدهی|بدهکار|مونده|مانده|باید' => 'بدهی شما', $paid => 'پرداختی شما'], 'moneyBy' => [$unpaid.'|بدهی|بدهکار|مونده|مانده|باید' => 'remaining|money', $paid => 'paidAmount|money'], 'also' => 'من بدهکار قبض پرداخت باید',
            'views' => [[$unpaid.'|بدهی|بدهکار|مونده|مانده|باید|مهلت|سررسید', 'پرداخت‌نشده', 'remaining', '>', 0], [$paid, 'پرداخت‌شده', 'remaining', '<=', 0], ['مهلت گذشته|عقب ?افتاده', 'با مهلت گذشته', 'isOverdue', '=', true], ['جریمه', 'جریمه‌دار', 'penaltyAmount', '>', 0], ['اجاره', 'اجاره', 'typeLabel', 'like', 'اجاره']], 'open' => '/pay/{id}', 'empty' => 'صورت‌حسابی برای شما صادر نشده است.',
        ],
        [
            'get' => 'my-payments', 'list' => 'items', 'noun' => 'پرداخت', 'many' => 'پرداخت‌های شما', 'words' => 'پرداخت من، پرداخت‌های من، پرداختی، رسید من، واریز من، تاریخچه پرداخت', 'like' => 'پول\S* (?:که |ی )?(?:دادم|پرداخت|واریز)\S*|پرداخت ?(?:ها|های|هام|هایم) ?من|(?:چقدر|چند ?بار|کی|اخرین|مجموع|جمع) .{0,15}پرداخت\S*|رسید\S*', 'not' => 'کارت|باید|بدهی|بدهکار|نشده|قبض|شارژ|مهلت|چطور', 'own' => true,
            'fields' => ['billNames|names' => 'بابت', 'amount|money' => 'مبلغ', 'at' => 'زمان', 'statusLabel' => 'وضعیت', 'methodLabel' => 'روش', 'trackingCode' => 'کد پیگیری', 'reviewNote' => 'توضیح مدیر'], 'roles' => ['title' => 'billNames|names', 'money' => 'amount|money', 'time' => 'at', 'state' => 'statusLabel'], 'also' => 'من رسید واریز', 'assume' => ['status', '=', 'success'], 'verb' => 'ثبت شده', 'total' => 'پرداخت‌های شما',
            'views' => [['در انتظار|منتظر|تایید ?نشده', 'در انتظار تأیید', 'status', '=', 'pending'], ['رد ?شده', 'ردشده', 'status', '=', 'rejected']], 'empty' => 'هنوز پرداختی نکرده‌اید.',
        ],
    ],
    'unit-expenses' => [[...$ledger, 'get' => 'my-ledger/expenses/report', 'noun' => 'هزینه', 'many' => 'هزینه‌ها', 'words' => 'هزینه، هزینه‌های من، هزینه کسبوکار، خرج', 'total' => 'هزینه‌های شما', 'link' => '/my-expenses', 'also' => 'من', 'own' => true, 'not' => 'سود|زیان|ضرر|منهای', 'empty' => 'هزینه‌ای ثبت نکرده‌اید.']],
    'unit-incomes' => [[...$ledger, 'get' => 'my-ledger/incomes/report', 'noun' => 'درآمد', 'many' => 'درآمدها', 'like' => 'فروخت\S*|فروش\S*', 'words' => 'درآمد، درآمدهای من، فروش، درآمد کسبوکار', 'total' => 'درآمدهای شما', 'link' => '/my-incomes', 'also' => 'من فروش فروختم فروختیم', 'own' => true, 'not' => 'سود|زیان|ضرر|منهای', 'empty' => 'درآمدی ثبت نکرده‌اید.'], [
        'get' => 'my-ledger/incomes/report', 'against' => 'my-ledger/expenses/report', 'list' => 'months', 'window' => 'range', 'own' => true, 'noun' => 'ماه', 'many' => 'سود شما', 'words' => 'سود، سود من، زیان، درآمد منهای هزینه', 'like' => 'سود\S*|زیان\S*|ضرر\S*|تراز\S*|درامد\S* منهای هزینه\S*|دخل و خرج',
        'fields' => ['label' => 'ماه', 'total|money' => 'درآمد', 'other|money' => 'هزینه', 'profit|money' => 'سود'], 'compute' => ['profit' => ['total', 'other']], 'roles' => ['title' => 'label', 'time' => 'label', 'money' => 'profit|money'], 'titled' => '', 'also' => 'من درامد هزینه منهای دخل خرج',
        'summed' => true, 'total' => 'سود شما', 'sumsOf' => ['total|money', 'other|money'], 'tell' => ['profit|money'], 'ask' => ['.*منهای' => 'profit|money'], 'link' => '/my-incomes', 'order' => ['.*(?:بیشترین|پر) ?سود' => ['profit|money', true, 'پرسودترین']],
    ]],
    'unit-information' => [[
        'get' => 'my-unit/information', 'list' => '.', 'single' => true, 'noun' => 'واحد شما', 'words' => 'طبقه من', 'like' => 'طبقه چندم|چندمین طبقه|طبقه (?:من|واحد|ام)(?!\pL)|(?:کدام|کدوم) طبقه', 'not' => 'سالن|استخر|تبلیغ|نمایشگر',
        'fields' => ['values.floor|floor' => 'طبقه', 'identity.number|count' => 'واحد', 'values.area|area' => 'متراژ', 'values.block' => 'بلوک', 'values.parking_count|count' => 'پارکینگ', 'values.storage_count|count' => 'انباری'],
        'roles' => ['title' => 'values.floor|floor'], 'ask' => ['.*طبقه' => 'values.floor|floor'],
    ]],
    'profile' => [[
        'get' => 'profile', 'list' => '.', 'single' => true, 'sensitive' => true, 'noun' => 'اطلاعات حساب شما', 'words' => 'کد ملی من، نام کاربری من، تاریخ تولد من', 'like' => '(?:کد ملی|کدملی|نام کاربری|تاریخ تولد|تولد)\S*|شماره (?:من|خودم|موبایلم|موبایل من)(?!\pL)|(?:اسم|نام) (?:من|خودم)(?!\pL)|اسمم', 'not' => 'چطور|عوض|تغییر|ویرایش|ثبت کن|سایت|فوتر',
        'fields' => ['profile.name' => 'نام', 'profile.phone' => 'موبایل', 'profile.username' => 'نام کاربری', 'profile.nationalId' => 'کد ملی', 'profile.birthDateLabel' => 'تاریخ تولد', 'profile.roleLabel' => 'نقش', 'profile.joinedAt' => 'عضو از'],
        'roles' => ['title' => 'profile.name'], 'ask' => ['کد ?ملی' => 'profile.nationalId', '(?:نام|اسم) کاربری' => 'profile.username', '.*تولد' => 'profile.birthDateLabel', 'شماره' => 'profile.phone', '(?:اسم|نام)' => 'profile.name'],
    ]],

    // ── پلتفرم ───────────────────────────────────────────────────────────────────────────────────────
    'platform-account' => [
        [
            'get' => 'system/plans', 'list' => 'plans', 'noun' => 'پلن', 'words' => 'پلن، مبلغ پلن، مبلغ هر واحد، تنظیمات حساب', 'like' => 'پلن\S*', 'not' => 'اشتراک|(?:کدام|کدوم|چند) (?:تا )?مجتمع|مجتمع\S* (?:روی|رو) ',
            'fields' => ['name' => 'پلن', 'complexTypeLabel' => 'نوع مجتمع', 'unitPriceLabel|rial' => 'هر واحد در ماه', 'is_active|bool' => 'فروش باز'], 'roles' => ['title' => 'name', 'money' => 'unitPriceLabel|rial', 'type' => 'complexTypeLabel'], 'sums' => false, 'also' => 'پلن فروش مبلغ', 'tell' => ['complexTypeLabel', 'unitPriceLabel|rial'],
            'views' => [['تجاری', 'تجاری', 'complex_type', '=', 'commercial'], ['مسکونی', 'مسکونی', 'complex_type', '=', 'residential'], ['بسته|متوقف', 'با فروش بسته', 'is_active', '=', false]],
        ],
        [
            'get' => 'system/pricing', 'list' => 'discounts', 'noun' => 'مدت', 'many' => 'تخفیف مدت‌ها', 'words' => 'تخفیف، تخفیف مدت، تخفیف یک ساله', 'like' => 'تخفیف\S*', 'fields' => ['months|count' => 'ماه', 'percent|percent' => 'تخفیف'], 'roles' => ['title' => 'months|count', 'money' => 'percent|percent'], 'sums' => false, 'titled' => 'مدت (ماه) ',
        ],
    ],
    'platform-complexes' => [[
        'get' => 'system/complexes', 'list' => 'data', 'numbered' => true, 'not' => 'اطلاعات|مشخصات|هزینه|درامد|بدهی|بدهکار|قبض|شارژ|پرداخت|صندوق|واحد \d|مالک|مستا?جر|ساکن|نگهبان|سرویس', 'noun' => 'مجتمع', 'words' => 'مجتمع، مجتمع‌ها، تعداد مجتمع، مجتمع معلق، اشتراک مجتمع', 'like' => '(?:کدام|کدوم|چند|تعداد|اخرین|اولین|همه|تمام|لیست)\S* (?:تا )?مجتمع\S*|مجتمع ?ها\S*|مجتمع\S* (?:معلق|فعال|تجاری|مسکونی)', 'count' => '{n} در پلتفرم هست', 'also' => 'اشتراک تموم تمام پایان مدیر عضو تجار مسکون',
        'fields' => ['name' => 'نام', 'typeLabel' => 'نوع', 'units|count' => 'واحد', 'users|count' => 'عضو', 'plan' => 'پلن', 'planEndsAt' => 'پایان اشتراک', 'primaryManager' => 'مدیر اصلی', 'createdAt' => 'ساخت', 'address' => 'نشانی', 'isSuspended|bool' => 'معلق', 'suspensionReason' => 'دلیل تعلیق'], 'show' => ['name', 'typeLabel', 'units', 'plan'],
        'roles' => ['title' => 'name', 'who' => 'primaryManager', 'time' => 'createdAt', 'end' => 'planEndsAt', 'type' => 'typeLabel', 'place' => 'address'], 'names' => ['primaryManager' => 'مدیر'], 'sums' => false, 'open' => '/system/complexes/{id}', 'empty' => 'مجتمعی پیدا نشد.',
        'views' => [['معلق', 'معلق', 'isSuspended', '=', true], ['تجاری(?! ازمایشی)', 'تجاری', 'type', '=', 'commercial'], ['مسکونی(?! ازمایشی)', 'مسکونی', 'type', '=', 'residential'], ['بدون (?:پلن|اشتراک)|بی ?اشتراک', 'بدون پلن', 'plan', 'empty'], ['حذف ?شده|بسته ?شده', 'حذف‌شده', 'isClosed', '=', true]],
        'order' => ['.*(?:بیشترین|بزرگ ?ترین|پر) ?(?:واحد|مجتمع)' => ['units|count', true, 'پرواحدترین'], '.*(?:بیشترین|پر) ?(?:عضو|کاربر|نفر)' => ['users|count', true, 'پرعضوترین'], '.*(?:زودتر|زودترین|رو به پایان|رو به اتمام|در حال اتمام|نزدیک)' => ['planEndsAt', null, '{x}ی که اشتراکش زودتر از همه تمام می‌شود']],
    ]],
    'platform-users' => [[
        'get' => 'system/members', 'list' => 'data', 'noun' => 'کاربر', 'words' => 'کاربر، کاربران، تعداد کاربر، اعضای پلتفرم', 'like' => '(?<!.)(?!.*(?:مجتمع|واحد \d)).*(?:چند|تعداد)\S* (?:تا |نفر )?(?:مدیر|مالک|مستا?جر)', 'count' => '{n} در پلتفرم هست', 'sensitive' => true, 'fields' => ['name' => 'نام', 'roleLabel' => 'نقش', 'complex.name' => 'مجتمع', 'phone' => 'موبایل', 'registeredAt' => 'ثبت‌نام', 'isActive|bool' => 'فعال'],
        'roles' => ['title' => 'name', 'who' => 'name', 'phone' => 'phone', 'time' => 'registeredAt', 'type' => 'roleLabel'], 'open' => '/system/members/{id}', 'empty' => 'کاربری پیدا نشد.', 'also' => 'مدیر مالک مستاجر پلتفرم سامانه ساکنا',
        'views' => [['مدیر\S*', '=مدیر', 'role', '=', 'complex_admin'], ['مالک\S*', '=مالک', 'role', '=', 'owner'], ['مستا?جر\S*', '=مستأجر', 'role', '=', 'tenant'], ['غیر ?فعال', 'غیرفعال', 'isActive', '=', false], ['بدون مجتمع|بی ?مجتمع', 'بدون مجتمع', 'complex', 'empty']],
    ]],
    'platform-purchases' => [
        [
            'get' => 'system/purchases', 'window' => 'month', 'list' => 'data', 'noun' => 'خرید', 'words' => 'خرید، خریدها، فروش، فروش ماه، فروش اشتراک، تراکنش', 'verb' => 'ثبت شده', 'total' => 'خریدهای پلتفرم', 'fields' => ['complexName' => 'مجتمع', 'amountLabel|rial' => 'مبلغ', 'kindLabel' => 'نوع', 'date' => 'تاریخ', 'buyerName' => 'خریدار', 'planLabel' => 'پلن', 'stateLabel' => 'وضعیت', 'transactionId' => 'شناسه‌ی تراکنش'],
            'roles' => ['title' => 'complexName', 'who' => 'buyerName', 'money' => 'amountLabel|rial', 'time' => 'date', 'type' => 'kindLabel', 'state' => 'stateLabel'], 'not' => 'امسال|پارسال|سال', 'views' => [['ناموفق', 'ناموفق', 'stateLabel', 'like', 'ناموفق'], ['موفق', 'موفق', 'stateLabel', '=', 'موفق']],
        ],
        [
            'get' => 'system/purchases/overview', 'list' => 'months', 'noun' => 'ماه', 'many' => 'فروش پلتفرم', 'words' => 'درآمد پلتفرم، فروش امسال، خرید امسال، درآمد امسال، فروش پلتفرم', 'like' => '(?:درامد|فروش|خرید)\S* .*(?:امسال|سال)|(?:درامد|فروش)\S* پلتفرم|(?:کدام|کدوم) ماه .*(?:فروش|خرید|درامد)', 'summed' => true, 'total' => 'فروش پلتفرم', 'also' => 'درامد فروش خرید پلتفرم',
            'fields' => ['label' => 'ماه', 'totalLabel|rial' => 'مبلغ', 'count|count' => 'تعداد'], 'roles' => ['title' => 'label', 'money' => 'totalLabel|rial', 'time' => 'period'], 'titled' => '',
        ],
    ],
    'platform-tickets' => [[
        'get' => 'system/tickets', 'list' => 'data', 'noun' => 'تیکت', 'words' => 'تیکت، تیکت‌ها، تیکت باز، پشتیبانی، تیکت بی‌پاسخ', 'fields' => ['title' => 'عنوان', 'statusLabel' => 'وضعیت', 'priorityLabel' => 'اولویت', 'topicLabel' => 'موضوع', 'sender.name' => 'فرستنده', 'complex' => 'مجتمع', 'assignee.name' => 'مسئول', 'createdAt' => 'ثبت'],
        'show' => ['title', 'statusLabel', 'sender.name', 'createdAt'], 'roles' => ['title' => 'title', 'who' => 'sender.name', 'state' => 'statusLabel', 'time' => 'createdAt', 'type' => 'topicLabel'], 'open' => '/system/tickets/{id}', 'empty' => 'تیکتی نیست.', 'defer' => [],
        'views' => [['بسته ?شده', 'بسته', 'status', '=', 'closed'], ['باز(?!\pL)|حل ?نشده', 'باز', 'status', '!=', 'closed'], ['بی ?پاسخ|پاسخ داده نشده|بدون پاسخ', 'بی‌پاسخ', 'status', '=', 'new']],
    ]],

];
