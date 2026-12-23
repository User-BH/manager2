<?php

namespace App\Http\Controllers\Api;

use App\Enums\ContactCategory;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\PhoneBookContactRequest;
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
        $complex = $this->requireComplex();

        return response()->json([
            ...$this->book->directory($complex, $request->user(), $this->term($request), max(1, $request->integer('page', 1))),
            'manages' => $this->book->manages($complex, $request->user()),
        ]);
    }

    /** مخاطبانِ غیرفعال و تاریخی — مسیر با `manager:primary` و `role:` بسته است (مدیر ۷.۵) */
    public function history(Request $request): JsonResponse
    {
        return response()->json($this->book->history($this->requireComplex(), $this->term($request), max(1, $request->integer('page', 1))));
    }

    /**
     * «اضافه کردن شماره تماس» — مدیر برای دفترچه‌ی مجتمع، واحد برای دفترچه‌ی خودش. صاحبِ ردیف را سرور از بیننده می‌گذارد.
     */
    public function store(PhoneBookContactRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $user = $request->user();
        $manages = $this->book->manages($complex, $user);

        if (! $manages && PhoneBookContact::query()->where('owner_user_id', $user->id)->where('is_active', true)->count() >= PhoneBook::MAX_OWN_CONTACTS) {
            throw DomainException::conflict('دفترچه‌ی شما پر است؛ اول چند شماره را حذف کنید.', 'phone_book.full');
        }

        $contact = new PhoneBookContact(['category' => ContactCategory::Other, ...$request->validated(), 'created_by' => $user->id]);
        $contact->forceFill(['owner_user_id' => $manages ? null : $user->id])->save();
        $this->audit('phone_book.created', 'افزودنِ مخاطب به دفترچه‌ی تلفن', $contact);

        return response()->json(['message' => 'شماره اضافه شد.', 'id' => $contact->id], 201);
    }

    public function update(PhoneBookContactRequest $request, PhoneBookContact $contact): JsonResponse
    {
        $this->guard($request, $contact);
        $contact->update($request->validated());
        $this->audit('phone_book.updated', 'ویرایشِ مخاطبِ دفترچه‌ی تلفن', $contact);

        return response()->json(['message' => 'شماره به‌روز شد.']);
    }

    /** غیرفعال‌سازی به‌جای حذف: مخاطبِ مجتمع به بخشِ تاریخیِ مدیر می‌رود و سابقه می‌ماند */
    public function deactivate(Request $request, PhoneBookContact $contact): JsonResponse
    {
        $this->guard($request, $contact);
        if ($contact->is_active) {
            $contact->forceFill(['is_active' => false, 'deactivated_at' => now(), 'deactivated_by' => $request->user()->id])->save();
            $this->audit('phone_book.deactivated', 'حذفِ مخاطب از دفترچه‌ی تلفن', $contact);
        }

        return response()->json(['message' => 'شماره از دفترچه حذف شد.']);
    }

    public function reactivate(Request $request, PhoneBookContact $contact): JsonResponse
    {
        $this->guard($request, $contact);
        if (! $contact->is_active) {
            $contact->forceFill(['is_active' => true, 'deactivated_at' => null, 'deactivated_by' => null])->save();
            $this->audit('phone_book.reactivated', 'فعال‌کردنِ دوباره‌ی مخاطبِ دفترچه‌ی تلفن', $contact);
        }

        return response()->json(['message' => 'مخاطب دوباره فعال شد.']);
    }

    /** مخاطبِ شخصیِ دیگری همان ۴۰۴ ِ «نیست» را دارد؛ مدیر هم از وجودش خبردار نمی‌شود */
    private function guard(Request $request, PhoneBookContact $contact): void
    {
        abort_unless($this->book->mayWrite($this->requireComplex(), $request->user(), $contact), 404);
    }

    /** لاگِ ممیزی را مدیر می‌بیند؛ پس فقط مخاطبِ خودِ مجتمع در آن می‌آید، نه دفترچه‌ی شخصیِ واحد */
    private function audit(string $action, string $label, PhoneBookContact $contact): void
    {
        if ($contact->owner_user_id === null) {
            Audit::log($action, $label, $contact);
        }
    }

    private function term(Request $request): ?string
    {
        $term = $request->query('q');

        return is_string($term) ? mb_substr($term, 0, 60) : null;
    }
}
