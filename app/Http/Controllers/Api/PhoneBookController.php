<?php

namespace App\Http\Controllers\Api;

use App\Enums\ContactCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\PhoneBookContactRequest;
use App\Http\Requests\UpdatePhoneBookSettingsRequest;
use App\Models\PhoneBookContact;
use App\Services\Community\PhoneBook;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * دفترچه‌ی تلفن (۱۴/۵؛ سندِ مدیر ۷، سندِ واحد ۱۹–۲۴). دیدن برای هر عضوِ مجتمع و آنچه هر بیننده می‌بیند از `PhoneBook`؛
 * نوشتن فقط مخاطبانِ غیرِ عضو، با «مدیریتِ ساکنان». کاربرِ واحد هیچ مسیرِ نوشتنی ندارد (واحد ۲۴).
 */
class PhoneBookController extends Controller
{
    public function __construct(private readonly PhoneBook $book) {}

    public function index(Request $request): JsonResponse
    {
        // تازه از دیتابیس: بستنِ شماره‌ی ساکنان باید در درخواستِ بعدی اثر کند، حتی در فرایندِ ماندگار
        $complex = $this->requireComplex()->refresh();
        $can = $this->book->capabilities($complex, $request->user());

        return response()->json([
            ...$this->book->directory($complex, $can['seeResidents'], $can['manage'], $this->term($request), $this->category($request), max(1, $request->integer('page', 1))),
            'categories' => $this->book->categories($can['seeResidents']),
            'contactCategories' => ContactCategory::options(),
            'can' => $can,
            'showResidents' => $can['configure'] ? $this->book->showsResidents($complex) : null,
        ]);
    }

    /** مخاطبانِ غیرفعال و تاریخی — مسیر با `manager:residents_view` و `role:` بسته است (مدیر ۷.۵) */
    public function history(Request $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $can = $this->book->capabilities($complex, $request->user());

        return response()->json($this->book->history($complex, $can['manage'], $this->term($request), max(1, $request->integer('page', 1))));
    }

    public function store(PhoneBookContactRequest $request): JsonResponse
    {
        $this->requireComplex();
        $contact = PhoneBookContact::create([...$request->validated(), 'created_by' => $request->user()->id]);
        Audit::log('phone_book.created', 'افزودنِ مخاطب به دفترچه‌ی تلفن', $contact);

        return response()->json(['message' => 'مخاطب اضافه شد.', 'id' => $contact->id], 201);
    }

    public function update(PhoneBookContactRequest $request, PhoneBookContact $contact): JsonResponse
    {
        $contact->update($request->validated());
        Audit::log('phone_book.updated', 'ویرایشِ مخاطبِ دفترچه‌ی تلفن', $contact);

        return response()->json(['message' => 'مخاطب به‌روز شد.']);
    }

    /** غیرفعال‌سازی به‌جای حذف: مخاطب به بخشِ تاریخی می‌رود و سابقه می‌ماند */
    public function deactivate(Request $request, PhoneBookContact $contact): JsonResponse
    {
        if ($contact->is_active) {
            $contact->forceFill(['is_active' => false, 'deactivated_at' => now(), 'deactivated_by' => $request->user()->id])->save();
            Audit::log('phone_book.deactivated', 'غیرفعال‌کردنِ مخاطبِ دفترچه‌ی تلفن', $contact);
        }

        return response()->json(['message' => 'مخاطب غیرفعال شد و در بخشِ تاریخی می‌ماند.']);
    }

    public function reactivate(PhoneBookContact $contact): JsonResponse
    {
        if (! $contact->is_active) {
            $contact->forceFill(['is_active' => true, 'deactivated_at' => null, 'deactivated_by' => null])->save();
            Audit::log('phone_book.reactivated', 'فعال‌کردنِ دوباره‌ی مخاطبِ دفترچه‌ی تلفن', $contact);
        }

        return response()->json(['message' => 'مخاطب دوباره فعال شد.']);
    }

    /** نمایشِ شماره‌ی ساکنان به ساکنان — فقط مدیرِ اصلی (مسیر: `manager:primary`) */
    public function settings(UpdatePhoneBookSettingsRequest $request): JsonResponse
    {
        $complex = $this->requireComplex()->refresh();
        $show = $request->boolean('show_residents');
        $this->book->setShowsResidents($complex, $show);
        Audit::log('phone_book.settings', 'تغییرِ نمایشِ شماره‌ی ساکنان در دفترچه‌ی تلفن', null, ['show_residents' => $show]);

        return response()->json(['message' => 'تنظیمِ دفترچه‌ی تلفن ذخیره شد.', 'showResidents' => $show]);
    }

    private function term(Request $request): ?string
    {
        $term = $request->query('q');

        return is_string($term) ? mb_substr($term, 0, 60) : null;
    }

    private function category(Request $request): ?string
    {
        $value = $request->query('category');

        return is_string($value) && $value !== '' ? mb_substr($value, 0, 20) : null;
    }
}
