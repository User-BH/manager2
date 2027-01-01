/**
 * کارخانه‌ی کلیدهای TanStack Query.
 *
 * ─── چرا فایلِ جدا و نه رشته‌ی درجا؟ ───────────────────────────────────────
 * کلید در TanStack Query هم شناسه‌ی کش است و هم دستگیره‌ی ابطال. اگر هر صفحه
 * کلیدِ خودش را درجا بسازد، دیر یا زود یکی `['units']` می‌نویسد و دیگری
 * `['unit-list']`، و آن‌وقت `invalidateQueries` بی‌صدا هیچ کاری نمی‌کند —
 * خطایی رخ نمی‌دهد، فقط UI تازه نمی‌شود. یافتنِ چنین باگی سخت است.
 *
 * ─── قاعده‌ی سلسله‌مراتب ────────────────────────────────────────────────────
 * کلیدها از کل به جزء چیده می‌شوند تا ابطالِ گروهی ممکن باشد:
 *
 *   queryKeys.units.all()        →  ['units']
 *   queryKeys.units.list(params) →  ['units', 'list', {...}]
 *
 * ابطالِ `['units']` هر دو را می‌گیرد، چون TanStack کلیدها را **پیشوندی**
 * تطبیق می‌دهد. پس پس از ساختنِ یک واحد کافی است `units.all()` را باطل کنید.
 *
 * ─── افزودنِ کلیدِ تازه ─────────────────────────────────────────────────────
 * همیشه `all()` را داشته باشید و بقیه را زیرِ آن ببرید. پارامترها را در یک شیء
 * بگذارید (نه چند عضوِ جدا) تا اضافه‌شدنِ فیلترِ بعدی کلیدهای قبلی را نشکند.
 */
export const queryKeys = {
  dashboard: {
    all: () => ['dashboard'] as const,
  },

  // ── واحدها و ساکنان ──────────────────────────────────────────────────────
  units: {
    all: () => ['units'] as const,
    // `page` از فاز ۶ِ مرحلهٔ ۵: هر صفحه کشِ خودش؛ پیشوندِ `units` برای ابطال همان می‌ماند
    list: (params: { search?: string; page?: number } = {}) => ['units', 'list', params] as const,
    // پرونده‌ی یک واحد با تاریخچه‌اش (R26)
    dossier: (id: number) => ['units', 'dossier', id] as const,
    // «اطلاعاتِ واحد» (مرحلهٔ ۱۰ · فاز ۷)
    information: (id: number) => ['units', 'information', id] as const,
  },

  // «اطلاعاتِ مجتمع» (مرحلهٔ ۱۰ · فاز ۷)
  complexInformation: {
    current: () => ['complex-information'] as const,
  },
  // «اطلاعات واحد» ِ خودِ عضو و «تنظیمات داشبورد» (۱۶/۵)
  myUnit: () => ['my-unit'] as const,
  dashboardPreferences: () => ['dashboard-preferences'] as const,

  residents: {
    all: () => ['residents'] as const,
    list: (params: { search: string; role: string; sort: string }) =>
      ['residents', 'list', params] as const,
    overview: (id: number) => ['residents', 'overview', id] as const,
    removed: (search: string) => ['residents', 'removed', search] as const,
  },

  managers: {
    all: () => ['managers'] as const,
    list: () => ['managers', 'list'] as const,
    members: (search: string, page: number) => ['managers', 'members', search, page] as const,
    unitMembers: (search: string) => ['managers', 'unit-members', search] as const,
  },

  // اعلان‌ها و سهمیه‌ی پیامک (R27)
  notifications: {
    all: () => ['notifications'] as const,
    history: (path: string) => ['notifications', 'history', path] as const,
  },

  platform: {
    all: () => ['platform'] as const,
    list: (kind: string, page: number) => ['platform', kind, page] as const,
  },

  smsCampaign: {
    all: () => ['sms-campaign'] as const,
  },

  // ── مالی ─────────────────────────────────────────────────────────────────
  bills: {
    all: () => ['bills'] as const,
    // صورت‌حساب‌های خودِ واحد: باز، تاریخچه و جزئیات (۱۶/۸)
    mine: (page = 1, period = '') => ['bills', 'mine', page, period] as const,
    mineOpen: (page: number) => ['bills', 'mine-open', page] as const,
    myDetail: (id: number) => ['bills', 'my-detail', id] as const,
    // قبض‌های صادرشده‌ی مدیر، فرمشان و جدولِ افرادِ هر قبض
    batches: (period: string, kind = '', history = false) =>
      ['bills', 'batches', period, kind, history] as const,
    // اجاره‌بها (۱۶/۹): زیرِ همان ریشه، چون صدورش قبض می‌سازد
    rents: (q: string) => ['bills', 'rents', q] as const,
    rentCandidates: (period: string, payer: string) =>
      ['bills', 'rent-candidates', period, payer] as const,
    rentSchedule: () => ['bills', 'rent-schedule'] as const,
    options: () => ['bills', 'options'] as const,
    bundles: () => ['bills', 'bundles'] as const,
    batch: (id: string | number) => ['bills', 'batch', String(id)] as const,
    people: (id: string, paid: boolean) => ['bills', 'people', id, paid] as const,
    detail: (id: string) => ['bills', 'detail', id] as const,
  },

  // هزینه‌ها و درآمدها (۱۶/۹): دفترِ مدیر و دفترِ خودِ واحد جدا می‌مانند
  ledger: {
    all: () => ['ledger'] as const,
    list: (kind: string, mine: boolean, params: string) =>
      ['ledger', kind, mine, 'list', params] as const,
    form: (kind: string, mine: boolean, id: string) => ['ledger', kind, mine, 'form', id] as const,
    report: (kind: string, mine: boolean, params: string) =>
      ['ledger', kind, mine, 'report', params] as const,
  },

  reports: {
    bills: (mine: boolean, params: string) => ['bills', 'report', mine, params] as const,
  },

  // ۱۶/۱۱: قراردادها و فضاهای تبلیغاتی
  contracts: {
    all: () => ['contracts'] as const,
    people: (q: string) => ['contracts', 'people', q] as const,
    person: (id: string) => ['contracts', 'person', id] as const,
    shelf: (shelf: string, folder: string) => ['contracts', 'shelf', shelf, folder] as const,
  },
  adSpaces: {
    all: () => ['ad-spaces'] as const,
    list: () => ['ad-spaces', 'list'] as const,
    one: (id: string) => ['ad-spaces', 'one', id] as const,
    contracts: (filter: { q: string; status: string; page: number }) =>
      ['ad-spaces', 'contracts', filter] as const,
    spaceContracts: (id: string) => ['ad-spaces', 'space-contracts', id] as const,
    reservations: (id: string) => ['ad-spaces', 'reservations', id] as const,
    schedule: (month: string) => ['ad-spaces', 'schedule', month] as const,
    report: (year: number) => ['ad-spaces', 'report', year] as const,
    // «جزئیات ۴»، بندِ ۱۰: رزروِ واحدها
    history: (path: string) => ['ad-spaces', 'history', path] as const,
    units: () => ['ad-spaces', 'units'] as const,
    unitSpace: (id: string) => ['ad-spaces', 'units', id] as const,
  },

  // ۱۴/۶: عملیاتِ مجتمع
  operations: {
    all: () => ['operations'] as const,
    services: () => ['operations', 'services'] as const,
    details: (kind: string, id: number) => ['operations', 'details', kind, id] as const,
    guards: () => ['operations', 'guards'] as const,
    guardDay: (date: string) => ['operations', 'guards', 'day', date] as const,
    reports: (params: { type: string; page: number }) => ['operations', 'reports', params] as const,
    // خسارت و شکایت (۱۶/۱۰): `box` نامِ مسیر است
    cases: (box: string, params: { from: string; status: string }) =>
      ['operations', 'cases', box, params] as const,
    case: (box: string, id: string) => ['operations', 'case', box, id] as const,

    calendar: (from: string, to: string) => ['operations', 'calendar', from, to] as const,
  },

  // ۱۶/۱۰: آیین‌نامه و رزروِ مشاعات
  rules: {
    all: () => ['rules'] as const,
    board: () => ['rules', 'board'] as const,
  },
  amenities: {
    all: () => ['amenities'] as const,
    list: () => ['amenities', 'list'] as const,
    week: (id: string, from: string) => ['amenities', 'week', id, from] as const,
    mine: () => ['amenities', 'mine'] as const,
    bookings: (id: string, past: boolean) => ['amenities', 'bookings', id, past] as const,
  },

  // ۱۴/۵: دفترچه‌ی تلفن و مدیران برای ساکن
  phoneBook: {
    all: () => ['phone-book'] as const,
    list: (search: string) => ['phone-book', 'list', search] as const,
  },

  // ۱۴/۴: تیکتِ پشتیبانی — تیکت‌های خودِ حساب و صفِ سوپر ادمین
  tickets: {
    all: () => ['tickets'] as const,
    list: (params: { page: number; state: string; q: string }) =>
      ['tickets', 'list', params] as const,
    detail: (id: string) => ['tickets', 'detail', id] as const,
    queue: (params: Record<string, string>) => ['tickets', 'queue', params] as const,
    staffDetail: (id: string) => ['tickets', 'staff', id] as const,
  },

  payments: {
    all: () => ['payments'] as const,
    /** بازپرداخت‌های معوق (۲۰۲۶-۱۰-۳۱) */
    refunds: () => ['payments', 'refunds'] as const,
    waiting: () => ['payments', 'waiting'] as const,
    history: (period: string, day: string) => ['payments', 'history', period, day] as const,
    mine: (period: string) => ['payments', 'mine', period] as const,
    /** صفحه‌ی پرداختِ یک قبضِ مشخص. */
    forBill: (billId: string | number) => ['payments', 'bill', String(billId)] as const,
  },

  // ── ارتباطات ─────────────────────────────────────────────────────────────
  announcements: {
    all: () => ['announcements'] as const,
    list: (page: number, focus: string) => ['announcements', 'list', page, focus] as const,
    form: (id: string) => ['announcements', 'form', id] as const,
    audience: () => ['announcements', 'audience'] as const,
  },

  // ── حسابِ کاربر ──────────────────────────────────────────────────────────
  profile: {
    all: () => ['profile'] as const,
  },

  // تقویم و یادآورها (۱۳/۷)
  reminders: {
    all: () => ['reminders'] as const,
    range: (from: string, to: string) => ['reminders', 'range', from, to] as const,
    detail: (id: number) => ['reminders', 'detail', id] as const,
    history: (page: number) => ['reminders', 'history', page] as const,
  },

  // دستیارِ داخلی (۱۳/۸): گفت‌وگوی همین حساب در همین زمینه
  assistant: {
    history: () => ['assistant', 'history'] as const,
  },

  subscription: {
    all: () => ['subscription'] as const,
    // «تاریخچه‌ی پرداخت‌ها» ِ تنظیماتِ حساب (۱۳/۶)
    history: (page: number) => ['subscription', 'history', page] as const,
    // «تنظیماتِ اشتراک» ِ مدیر (۱۶/۳) — چهار بخش
    manage: () => ['subscription', 'manage'] as const,
  },

  // ── جست‌وجوی سراسری: صفحه‌های یک گروه (۱۰/۸) ──────────────────────────────
  search: {
    group: (q: string, group: string, page: number) => ['search', 'group', q, group, page] as const,
  },

  // ── پیام‌رسان (فاز ۱۲) ────────────────────────────────────────────────────
  messenger: {
    all: () => ['messenger'] as const,
    // با عبارتِ جست‌وجو و شمارِ صفحه‌ها (۱۰/۸)؛ پیشوندِ `all` همه را با هم باطل می‌کند
    conversations: (q = '', pages = 1) => ['messenger', 'conversations', q, pages] as const,
    // اطلاعاتِ گروه با شمارِ صفحه‌های اعضا (۱۰/۹)
    info: (id: number, pages = 1) => ['messenger', 'info', id, pages] as const,
    // صفِ گزارش‌های پیام برای مدیر (فاز ۱۴)
  },

  // ── بلاگ (فاز ۱۱) ────────────────────────────────────────────────────────
  blog: {
    all: () => ['blog'] as const,
    posts: (params: { q?: string; status?: string; page?: number } = {}) =>
      ['blog', 'posts', params] as const,
    post: (id: number) => ['blog', 'post', id] as const,
    categories: () => ['blog', 'categories'] as const,
  },

  // ── تنظیماتِ مجتمع ───────────────────────────────────────────────────────
  settings: {
    all: () => ['settings'] as const,
    /** حسابِ تسویه‌ی تسهیم (۲۰۲۶-۱۰-۳۱) */
    settlement: () => ['settings', 'settlement'] as const,
  },

  backups: {
    all: () => ['backups'] as const,
  },

  // ── پنلِ ادمینِ کل ────────────────────────────────────────────────────────
  members: {
    all: () => ['members'] as const,
    list: (params: { q?: string } = {}) => ['members', 'list', params] as const,
  },

  // دعوت‌های دریافتیِ کاربر در «حالتِ اولیه» (R21)
  invitations: {
    all: () => ['invitations'] as const,
  },

  // دعوت‌های فرستاده‌ی مجتمعِ فعال، برای دیدن و ابطال (مرحلهٔ ۹ · فاز ۶)
  sentInvitations: {
    all: () => ['sent-invitations'] as const,
    list: (kind: 'residents' | 'managers') => ['sent-invitations', kind] as const,
    // ۱۴/۵: تاریخچه و گزینه‌های دعوتِ چندشماره
    history: (params: { kind: string; status: string; page: number }) =>
      ['sent-invitations', 'history', params] as const,
    bulkOptions: () => ['sent-invitations', 'bulk'] as const,
  },

  // درخواست‌های پیوستن که مدیر باید پاسخ بدهد (R21b)
  joinRequests: {
    all: () => ['join-requests'] as const,
    received: () => ['join-requests', 'received'] as const,
  },
  // QR ِ دعوت (درخواست) و لینکِ دعوت (عضویتِ مستقیم) ِ همین مجتمع (۱۰/۵، ۱۶/۶)
  joinLink: {
    current: (channel: 'qr' | 'direct') => ['join-link', channel] as const,
  },

  system: {
    all: () => ['system'] as const,
    // آمارِ کلِ پلتفرم (R29)
    stats: () => ['system', 'stats'] as const,
    ads: () => ['system', 'ads'] as const,
    auditLogs: (params: { query?: string } = {}) => ['system', 'audit-logs', params] as const,
    backups: () => ['system', 'backups'] as const,
    complexes: (params: { q?: string; status?: string } = {}) =>
      ['system', 'complexes', params] as const,
    // تاریخچه‌ی «حذف شده‌ها» («جزئیات ۸»، بندِ ۱)
    deleted: (kind: string, params: { q: string; date: string }) =>
      ['system', 'deleted', kind, params] as const,
    plans: () => ['system', 'plans'] as const,
    // قیمتِ هر واحد و تخفیفِ مدت‌ها (۱۶/۱۲)
    pricing: () => ['system', 'pricing'] as const,
    siteSettings: () => ['system', 'site-settings'] as const,
    // صفِ بازخوردهای صفحه‌ی پشتیبانی (مرحلهٔ ۷ · فاز ۴)
    feedback: (params: { status?: string; page?: number } = {}) =>
      ['system', 'feedback', params] as const,
    sms: () => ['system', 'sms'] as const,
    settlementAccounts: () => ['system', 'settlement'] as const,
    // «خریدها» (۱۶/۱۲)
    purchases: (params: object) => ['system', 'purchases', params] as const,
    purchaseOverview: (year: string) => ['system', 'purchase-overview', year] as const,
    observability: () => ['system', 'observability'] as const,
  },
} as const
