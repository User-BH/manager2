<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DecideFundEntryRequest;
use App\Http\Requests\StoreFundEntryRequest;
use App\Http\Requests\VoidFinanceRequest;
use App\Models\FundEntry;
use App\Services\Account\ManagerAuthority;
use App\Services\Finance\FundEntries;
use App\Services\Finance\FundLedger;
use App\Support\Jalali;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * صندوقِ ساختمان برای مدیر (۱۴/۳؛ سندِ مدیر ۱۳) — صورت‌حسابِ بازه با مانده‌ی آغاز و پایان، مانده‌ی هر روز، برداشت‌های در
 * انتظار، و ردیف‌های دستی. قابلیتِ پلنِ حرفه‌ای (`entitled:building_fund`).
 */
class FundController extends Controller
{
    public function __construct(private readonly FundLedger $ledger, private readonly FundEntries $entries) {}

    public function index(Request $request, ManagerAuthority $authority): JsonResponse
    {
        $complex = $this->requireComplex();
        $to = CarbonImmutable::parse((string) $request->query('to', now()->toDateString()));
        $from = CarbonImmutable::parse((string) $request->query('from', $to->subDays(30)->toDateString()));
        abort_if($from->gt($to) || $from->diffInDays($to) > 731, 422, 'بازه نامعتبر یا بیش از دو سال است.');

        return response()->json([
            'balance' => $this->ledger->balanceAt($complex),
            'currency' => $complex->currencyLabel(),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'statement' => $this->ledger->statement($complex, $from, $to),
            'canDecide' => $request->user()->isSuperAdmin() || $authority->isPrimary($request->user(), $complex->id),
            'hasOpening' => FundEntry::query()->where('kind', FundEntry::OPENING)->exists(),
            'pending' => FundEntry::query()->with('requester:id,name')->where('status', FundEntry::PENDING)->latest()->get()
                ->map(fn (FundEntry $e) => $this->present($e))->values(),
            'manual' => FundEntry::query()->with('requester:id,name')->where('status', '!=', FundEntry::PENDING)->latest()->limit(30)->get()
                ->map(fn (FundEntry $e) => $this->present($e))->values(),
        ]);
    }

    public function store(StoreFundEntryRequest $request): JsonResponse
    {
        $complex = $this->requireComplex();
        $data = $request->validated();
        $on = CarbonImmutable::parse($data['occurred_on']);
        $amount = (float) $data['amount'];

        $entry = match ($data['kind']) {
            FundEntry::OPENING => $this->entries->opening($complex, $request->user(), $amount, $data['reason'], $data['reference'] ?? null, $on),
            FundEntry::WITHDRAWAL => $this->entries->withdraw($complex, $request->user(), $amount, $data['reason'], $data['reference'] ?? null, $on),
            default => $this->entries->adjust($complex, $request->user(), (string) $data['direction'], $amount, $data['reason'], $data['reference'] ?? null, $on),
        };

        return response()->json([
            'message' => $entry->status === FundEntry::PENDING
                ? 'برداشت ثبت شد و پس از تأییدِ مدیرِ اصلی از صندوق کم می‌شود.'
                : $entry->kindLabel().' ثبت شد.',
            'entry' => $this->present($entry),
        ], 201);
    }

    public function decide(DecideFundEntryRequest $request, FundEntry $entry): JsonResponse
    {
        $row = $this->entries->decide($entry, $request->user(), $request->boolean('approve'), $request->validated('note'));

        return response()->json(['message' => $row->status === FundEntry::POSTED ? 'برداشت تأیید شد.' : 'برداشت رد شد.', 'entry' => $this->present($row)]);
    }

    public function reverse(VoidFinanceRequest $request, FundEntry $entry): JsonResponse
    {
        $row = $this->entries->reverse($entry, $request->user(), $request->validated('reason'));

        return response()->json(['message' => 'برگشت ثبت شد.', 'entry' => $this->present($row)], 201);
    }

    /** @return array<string, mixed> */
    private function present(FundEntry $e): array
    {
        return [
            'id' => $e->id,
            'kind' => $e->kind,
            'kindLabel' => $e->kindLabel(),
            'direction' => $e->direction,
            'amount' => (float) $e->amount,
            'occurredOn' => Jalali::date($e->occurred_on),
            'reason' => $e->reason,
            'reference' => $e->reference,
            'status' => $e->status,
            'statusLabel' => $e->statusLabel(),
            'requestedBy' => $e->requester?->name,
            'decisionNote' => $e->decision_note,
            'reversible' => $e->status === FundEntry::POSTED && $e->kind !== FundEntry::REVERSAL
                && ! FundEntry::query()->where('reverses_id', $e->id)->exists(),
        ];
    }
}
